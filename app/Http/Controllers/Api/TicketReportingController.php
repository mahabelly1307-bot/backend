<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rating;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TicketReportingController extends Controller
{
    private const HEADERS = ['Référence', 'Titre', 'Statut', 'Priorité', 'Catégorie', 'Créé le', 'Échéance de résolution'];

    public function dashboard(Request $request): JsonResponse
    {
        $query = $this->tickets($request);
        $responses = (clone $query)->whereNotNull('first_response_due_at')->whereNotNull('first_response_at')
            ->whereHas('status', fn ($status) => $status->where('slug', '!=', 'cancelled'));
        $resolutions = (clone $query)->whereNotNull('due_at')->whereNotNull('resolved_at')
            ->whereHas('status', fn ($status) => $status->where('slug', '!=', 'cancelled'));
        $monthly = (clone $query)->selectRaw('SUBSTR(tickets.created_at, 1, 7) AS period, COUNT(*) AS total')
            ->groupByRaw('SUBSTR(tickets.created_at, 1, 7)')->orderBy('period')->get();
        $ratings = Rating::whereIn('ticket_id', (clone $query)->select('tickets.id'));
        $driver = $query->getConnection()->getDriverName();

        return response()->json(['data' => [
            'total' => (clone $query)->count(),
            'overdue' => (clone $query)->overdue()->count(),
            'open' => (clone $query)->open()->count(),
            'unassigned' => (clone $query)->open()->whereDoesntHave('activeAssignment')->count(),
            'by_status' => $this->countsBy($query, 'statuses', 'status_id'),
            'by_priority' => $this->countsBy($query, 'priorities', 'priority_id'),
            'by_category' => $this->countsBy($query, 'categories', 'category_id'),
            'by_department' => $this->countsBy($query, 'departments', 'department_id'),
            'monthly' => $monthly,
            'average_response_minutes' => $this->averageMinutes($responses, 'first_response_at', $driver),
            'average_resolution_minutes' => $this->averageMinutes($resolutions, 'resolved_at', $driver),
            'rating_count' => (clone $ratings)->count(),
            'rating_average' => (clone $ratings)->avg('score'),
            'response_sla' => ['on_time' => (clone $responses)->whereColumn('first_response_at', '<=', 'first_response_due_at')->count(), 'completed' => $responses->count()],
            'resolution_sla' => ['on_time' => (clone $resolutions)->whereColumn('resolved_at', '<=', 'due_at')->count(), 'completed' => $resolutions->count()],
        ]]);
    }

    private function countsBy(Builder $tickets, string $table, string $foreignKey)
    {
        return (clone $tickets)->leftJoin($table, "$table.id", '=', "tickets.$foreignKey")
            ->selectRaw("$table.id, $table.name, COUNT(*) AS total")
            ->groupBy("$table.id", "$table.name")->orderByDesc('total')->orderBy("$table.name")->get();
    }

    private function averageMinutes(Builder $query, string $end, string $driver): ?float
    {
        $seconds = $driver === 'sqlite'
            ? "strftime('%s', $end) - strftime('%s', created_at)"
            : "TIMESTAMPDIFF(SECOND, created_at, $end)";
        $average = (clone $query)->selectRaw("AVG($seconds) AS seconds")->toBase()->first()->seconds;

        return $average === null ? null : round((float) $average / 60, 1);
    }

    public function csv(Request $request): StreamedResponse
    {
        $query = $this->tickets($request);

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fputcsv($output, self::HEADERS, ';', '"', '');
            foreach ($this->reportRows($query) as $row) {
                fputcsv($output, array_map($this->csvCell(...), $row), ';', '"', '');
            }
            fclose($output);
        }, 'tickets-supportdesk.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function xlsx(Request $request): BinaryFileResponse
    {
        $query = $this->tickets($request);
        abort_if((clone $query)->count() > 50000, 422, 'Choisissez une période plus courte pour exporter ce rapport.');
        $path = tempnam(sys_get_temp_dir(), 'supportdesk-xlsx-');
        abort_if($path === false, 503, 'Impossible de préparer le fichier.');

        $writer = new Writer;
        try {
            $writer->openToFile($path);
            try {
                $writer->addRow(Row::fromValues(self::HEADERS));
                foreach ($this->reportRows($query) as $row) {
                    $writer->addRow(new Row(array_map(fn (?string $value) => new StringCell($value ?? '', null), $row)));
                }
            } finally {
                $writer->close();
            }
        } catch (Throwable $error) {
            @unlink($path);
            throw $error;
        }

        return response()->download($path, 'tickets-supportdesk.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    public function pdf(Request $request): Response
    {
        $query = $this->tickets($request);
        abort_if((clone $query)->count() > 500, 422, 'Choisissez une période comprenant au plus 500 tickets.');

        $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false]);
        $document = new Dompdf($options);
        $document->loadHtml(view('reports.tickets', ['headers' => self::HEADERS, 'rows' => $this->reportRows($query)])->render(), 'UTF-8');
        $document->setPaper('a4', 'landscape');
        $document->render();

        return response($document->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="tickets-supportdesk.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return Generator<int, list<string|null>> */
    private function reportRows(Builder $query): Generator
    {
        $query->with('status:id,name', 'priority:id,name', 'category:id,name');
        foreach ($query->lazyById(250) as $ticket) {
            yield [
                $ticket->reference, $ticket->title, $ticket->status->name, $ticket->priority->name,
                $ticket->category->name, $ticket->created_at->toIso8601String(), $ticket->due_at?->toIso8601String(),
            ];
        }
    }

    private function tickets(Request $request): Builder
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $query = Ticket::visibleTo($user);
        if ($user->isCompanyClient()) {
            $query->where('tickets.company_id', $user->company_id);
        }
        if (isset($filters['from'])) {
            $query->where('tickets.created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where('tickets.created_at', '<', CarbonImmutable::parse($filters['to'])->addDay()->startOfDay());
        }
        foreach (['department_id', 'category_id'] as $key) {
            if (isset($filters[$key])) {
                $query->where('tickets.'.$key, $filters[$key]);
            }
        }

        return $query;
    }

    private function csvCell(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[\p{Z}\p{C}]*[=+@\-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
    }
}
