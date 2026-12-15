<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\StoreTicketRequest;
use App\Http\Resources\TicketHistoryResource;
use App\Http\Resources\TicketResource;
use App\Models\Category;
use App\Models\Department;
use App\Models\Company;
use App\Models\Setting;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaService;
use App\Services\TicketWorkflow;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicketController extends Controller
{
    private const RELATIONS = [
        'category', 'priority', 'status', 'department',
        'user:id,name', 'company:id,name', 'activeAssignment.technician:id,name', 'resolvedBy:id,name',
    ];

    private const PUBLIC_EVENTS = [
        'created', 'assigned', 'resolved', 'closed', 'on_hold', 'reopened', 'cancelled',
        'ticket.created', 'ticket.assigned', 'ticket.auto_assigned', 'ticket.reassigned', 'ticket.updated',
        'ticket.priority_changed', 'ticket.in_progress', 'ticket.on_hold', 'ticket.resolved',
        'ticket.closed', 'ticket.reopened', 'ticket.cancelled',
        'comment.created', 'comment.updated', 'comment.deleted',
    ];

    public function __construct(private TicketWorkflow $workflow) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Ticket::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status_id' => ['nullable', 'integer', 'min:1'],
            'priority_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'technician_id' => ['nullable', 'integer', 'min:1'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('created_from'), 'after_or_equal:created_from')],
            'sort' => ['nullable', Rule::in(['created_at', '-created_at', 'updated_at', '-updated_at', 'due_at', '-due_at'])],
            'archived' => ['sometimes', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->tickets($request->user(), $request->boolean('archived'));

        if (isset($filters['search'])) {
            $query->search($filters['search']);
        }

        foreach (['status_id', 'priority_id', 'category_id', 'department_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['technician_id'])) {
            $query->forTechnician($filters['technician_id']);
        }

        if (isset($filters['created_from'])) {
            $query->where('created_at', '>=', $filters['created_from'].' 00:00:00');
        }

        if (isset($filters['created_to'])) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters['created_to'])->addDay()->startOfDay());
        }

        $sort = $filters['sort'] ?? '-created_at';
        $descending = str_starts_with($sort, '-');
        $direction = $descending ? 'desc' : 'asc';

        return TicketResource::collection(
            $query->with(self::RELATIONS)->orderBy(ltrim($sort, '-'), $direction)->orderBy('id', $direction)
                ->paginate($request->integer('per_page', (int) Setting::getValue('tickets_per_page', 15)))
                ->withQueryString()
        );
    }

    public function store(StoreTicketRequest $request, SlaService $sla): JsonResponse
    {
        $ticket = DB::transaction(function () use ($request, $sla) {
            $data = $request->validated();

            $status = Status::where('slug', TicketStatus::NEW->value)->firstOrFail();
            $actor = $request->user();
            $owner = $actor;
            if (isset($data['client_id'])) {
                abort_unless($actor->isAdmin(), 403);
                $owner = User::clients()->active()->lockForUpdate()->find($data['client_id']);
                if ($owner === null) {
                    throw ValidationException::withMessages(['client_id' => 'Choisissez un client actif.']);
                }
            }
            $companyId = $owner->isCompanyClient() ? $owner->company_id : null;
            abort_if($owner->isCompanyClient() && $companyId === null, 403);
            if ($owner->isClient() && $companyId === null && isset($data['department_id'])) {
                throw ValidationException::withMessages(['department_id' => 'Les tickets individuels sont sans département.']);
            }
            $this->ensureActiveReferences($data, $companyId ?? Company::INTERNAL_ID);

            $ticket = new Ticket(Arr::except($data, ['client_id']));
            $ticket->user_id = $owner->id;
            $ticket->company_id = $companyId;
            $ticket->status()->associate($status);
            $ticket->created_at = now();
            $ticket->fill($sla->calculateDeadlines($ticket->priority_id, $ticket->created_at));
            $ticket->save();

            $this->record($request, $ticket, 'ticket.created', 'Ticket créé.', null,
                $ticket->only(['reference', 'category_id', 'priority_id', 'status_id', 'department_id']));

            $technician = $this->workflow->autoAssignOnCreation($ticket, $request->user());
            if ($technician !== null) {
                $this->record($request, $ticket, 'ticket.auto_assigned', 'Technicien affecté automatiquement.',
                    ['status_id' => $status->id], ['technician_id' => $technician, 'status_id' => $ticket->status_id]);
            }

            return $ticket->load(self::RELATIONS);
        }, attempts: 3);

        return (new TicketResource($ticket))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, string $ticket): TicketResource
    {
        $model = $this->tickets($request->user(), $request->boolean('archived'))
            ->with(self::RELATIONS)->findOrFail($ticket);
        Gate::authorize('view', $model);

        return new TicketResource($model);
    }

    public function update(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('update', $model);

            $data = $request->validate([
                'title' => ['sometimes', 'required', 'string', 'max:255'],
                'description' => ['sometimes', 'required', 'string', 'max:10000'],
                'category_id' => ['sometimes', 'required', 'integer', 'min:1'],
                'department_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ]);
            $model->fill($data);

            $changed = array_keys($model->getDirty());
            if ($changed === []) {
                return;
            }

            $references = array_intersect_key($data, array_flip($changed));
            $companyId = null;
            if (isset($references['department_id'])) {
                if ($model->company_id === null && $model->user?->isClient()) {
                    throw ValidationException::withMessages(['department_id' => 'Les tickets individuels sont sans département.']);
                }
                $companyId = $model->company_id ?? Company::INTERNAL_ID;
            }
            $this->ensureActiveReferences($references, $companyId);

            $before = $model->getOriginal();
            $model->save();
            $metadata = array_intersect($changed, ['category_id', 'department_id']);

            $this->record($request, $model, 'ticket.updated', 'Ticket modifié.',
                array_intersect_key($before, array_flip($metadata)),
                $model->only($metadata) + ['changed_fields' => $changed]);
        });
    }

    public function updateContactPhone(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('updateContactPhone', $model);
            $data = $request->validate(['contact_phone' => StoreTicketRequest::CONTACT_PHONE_RULES], StoreTicketRequest::CONTACT_PHONE_MESSAGES);
            $model->fill($data);

            if ($model->isDirty('contact_phone')) {
                $model->save();
                $this->record($request, $model, 'ticket.updated', 'Téléphone de contact modifié.');
            }
        });
    }

    public function priority(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('changePriority', $model);

            $request->validate(['priority_id' => ['required', 'integer', Rule::exists('priorities', 'id')]]);
            $priorityId = $request->integer('priority_id');
            $previous = $model->priority_id;

            if ($previous !== $priorityId) {
                $model->update(['priority_id' => $priorityId]);
                $this->record($request, $model, 'ticket.priority_changed', 'Priorité modifiée.',
                    ['priority_id' => $previous], ['priority_id' => $priorityId]);
            }
        });
    }

    public function transition(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            $data = $request->validate([
                'status' => ['required', Rule::enum(TicketStatus::class)],
                'resolution' => ['required_if:status,resolved', 'nullable', 'string', 'max:10000'],
                'reason' => ['required_if:status,reopened', 'nullable', 'string', 'max:2000'],
            ]);

            $target = TicketStatus::from($data['status']);
            $previous = $model->status_id;
            $this->workflow->transition($model, $target, $data, $request->user());

            $description = 'Statut modifié vers « '.$target->label().' ».';
            if ($target === TicketStatus::REOPENED) {
                $description .= ' Motif : '.$data['reason'];
            }

            $this->record($request, $model, 'ticket.'.$target->value, $description,
                ['status_id' => $previous], ['status_id' => $model->status_id]);
        });
    }

    public function assign(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('assign', $model);

            $data = $request->validate([
                'technician_id' => ['required', 'integer', 'min:1'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ]);

            $technician = $request->integer('technician_id');
            $previousStatus = $model->status_id;
            $previous = $this->workflow->assign($model, $request->user(), $technician, $data['notes'] ?? null);

            if ($previous !== $technician) {
                $this->record($request, $model, $previous === null ? 'ticket.assigned' : 'ticket.reassigned',
                    $previous === null ? 'Technicien affecté.' : 'Technicien réaffecté.',
                    ['technician_id' => $previous, 'status_id' => $previousStatus],
                    ['technician_id' => $technician, 'status_id' => $model->status_id]);
            }
        });
    }

    public function unassign(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('assign', $model);
            $previousStatus = $model->status_id;
            $previous = $this->workflow->unassign($model);

            if ($previous !== null) {
                $this->record($request, $model, 'ticket.unassigned', 'Affectation terminée.',
                    ['technician_id' => $previous, 'status_id' => $previousStatus],
                    ['technician_id' => null, 'status_id' => $model->status_id]);
            }
        });
    }

    public function assignments(Request $request, string $ticket): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'manager']), 403);
        $model = $this->tickets($request->user())->findOrFail($ticket);

        return response()->json($model->assignments()
            ->with(['technician:id,name', 'assignedBy:id,name'])->orderByDesc('id')->paginate(20));
    }

    public function cancel(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('cancel', $model);
            $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
            $previous = $model->status_id;
            $this->workflow->transition($model, TicketStatus::CANCELLED, [], $request->user());
            $this->record($request, $model, 'ticket.cancelled', 'Ticket annulé. Motif : '.$data['reason'],
                ['status_id' => $previous], ['status_id' => $model->status_id]);
        });
    }

    public function destroy(Request $request, string $ticket): Response
    {
        $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('delete', $model);
            $model->delete();
            $this->record($request, $model, 'ticket.archived', 'Ticket archivé.');
        });

        return response()->noContent();
    }

    public function restore(Request $request, string $ticket): TicketResource
    {
        return $this->mutate($request, $ticket, function (Ticket $model) use ($request) {
            Gate::authorize('restore', $model);
            $model->restore();
            $this->record($request, $model, 'ticket.restored', 'Ticket restauré.');
        }, archived: true);
    }

    public function history(Request $request, string $ticket): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $model = $this->tickets($request->user(), $request->boolean('archived'))->findOrFail($ticket);
        Gate::authorize('view', $model);

        $history = $model->histories()->with('user:id,name');
        if ($request->user()->isClient()) {
            $history->whereIn('action', self::PUBLIC_EVENTS);
        }

        return TicketHistoryResource::collection(
            $history->latest()->orderByDesc('id')->paginate($request->integer('per_page', 15))->withQueryString()
        );
    }

    private function mutate(Request $request, string $id, Closure $change, bool $archived = false): TicketResource
    {
        $ticket = DB::transaction(function () use ($request, $id, $change, $archived) {
            $model = $this->tickets($request->user(), $archived)->lockForUpdate()->findOrFail($id);
            Gate::authorize('view', $model);
            $change($model);

            return $model->load(self::RELATIONS);
        }, attempts: 3);

        return new TicketResource($ticket);
    }

    private function ensureActiveReferences(array $data, ?int $companyId): void
    {
        if (isset($data['category_id']) && Category::active()->lockForUpdate()->find($data['category_id']) === null) {
            throw ValidationException::withMessages(['category_id' => 'Choisissez une catégorie active.']);
        }

        if (isset($data['department_id'])) {
            Department::forClient($data['department_id'], $companyId);
        }
    }

    private function record(
        Request $request,
        Ticket $ticket,
        string $action,
        string $description,
        ?array $old = null,
        ?array $new = null,
    ): void {
        $this->workflow->record($ticket, $request->user(), $request->ip(), $action, $old, $new, $description);
    }

    /** @return Builder<Ticket> */
    private function tickets(User $user, bool $archived = false): Builder
    {
        $query = Ticket::query();

        if ($archived) {
            Gate::forUser($user)->authorize('viewArchives', Ticket::class);

            return $query->onlyTrashed();
        }

        return $query->visibleTo($user);
    }
}
