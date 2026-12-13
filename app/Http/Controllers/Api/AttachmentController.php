<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Setting;
use App\Models\Ticket;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AttachmentController extends Controller
{
    public const TYPES = ['jpg', 'jpeg', 'png', 'pdf', 'docx', 'xlsx', 'txt'];

    private const MIME_BY_EXTENSION = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'txt' => 'text/plain',
    ];

    public function index(Request $request, string $ticket): JsonResponse
    {
        $model = $this->ticket($request, $ticket);

        return response()->json($this->visibleAttachments($request, $model)
            ->select(['id', 'comment_id', 'original_name', 'mime_type', 'size', 'created_at'])
            ->orderByDesc('id')->paginate(20));
    }

    public function store(Request $request, string $ticket): JsonResponse
    {
        $model = $this->ticket($request, $ticket);
        Gate::authorize('create', [Attachment::class, $model]);

        $types = Setting::getValue('allowed_attachment_types', self::TYPES);
        $types = array_values(array_intersect(self::TYPES, is_array($types) ? $types : self::TYPES));
        abort_if($types === [], 403, 'Les téléversements sont désactivés.');
        $max = max(1, min(25, (int) Setting::getValue('max_attachment_size_mb', 10)));
        $data = $request->validate([
            'comment_id' => ['nullable', 'integer', 'min:1'],
            'files' => ['required', 'array', 'min:1', 'max:5'],
            'files.*' => ['bail', 'required', 'file', 'max:'.($max * 1024),
                function (string $attribute, UploadedFile $file, Closure $fail) use ($types): void {
                    $extension = strtolower($file->getClientOriginalExtension());
                    if (! in_array($extension, $types, true) || $file->getMimeType() !== self::MIME_BY_EXTENSION[$extension]) {
                        $fail('Le type réel du fichier ne correspond pas à une extension autorisée.');
                    }
                },
            ],
        ]);

        $files = [];
        try {
            foreach ($request->file('files') as $file) {
                $name = Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 255, '');
                $mime = $file->getMimeType();
                $size = $file->getSize();
                $path = $file->storeAs('ticket-attachments', (string) Str::uuid(), 'local');
                abort_if($path === false, 503, 'Le stockage est indisponible.');
                $files[] = ['path' => $path, 'original_name' => $name, 'mime_type' => $mime, 'size' => $size];
            }

            $records = DB::transaction(function () use ($request, $ticket, $data, $files) {
                $model = $this->ticket($request, $ticket, lock: true);
                Gate::authorize('create', [Attachment::class, $model]);
                $commentId = $data['comment_id'] ?? null;
                if ($commentId !== null) {
                    $comments = $model->comments();
                    if ($request->user()->isClient()) {
                        $comments->public();
                    }
                    $comment = $comments->lockForUpdate()->findOrFail($commentId);
                    $comment->setRelation('ticket', $model);
                    Gate::authorize('view', $comment);
                    abort_unless($comment->user_id === $request->user()->id, 403);
                }

                return $model->attachments()->createMany(array_map(fn (array $file): array => $file + [
                    'user_id' => $request->user()->id, 'comment_id' => $commentId,
                ], $files));
            }, attempts: 3);
        } catch (Throwable $error) {
            Storage::disk('local')->delete(array_column($files, 'path'));
            throw $error;
        }

        return response()->json(['data' => $records], 201);
    }

    public function download(Request $request, string $ticket, string $attachment): StreamedResponse
    {
        $model = $this->ticket($request, $ticket);
        $file = $this->visibleAttachments($request, $model)->findOrFail($attachment);
        Gate::authorize('download', $file);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->path), 404);
        $preview = $request->boolean('preview') && in_array($file->mime_type, ['image/jpeg', 'image/png', 'application/pdf'], true);

        return $disk->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ], $preview ? 'inline' : 'attachment');
    }

    public function destroy(Request $request, string $ticket, string $attachment): Response
    {
        $path = DB::transaction(function () use ($request, $ticket, $attachment) {
            $model = $this->ticket($request, $ticket, lock: true);
            $file = $this->visibleAttachments($request, $model)->lockForUpdate()->findOrFail($attachment);
            Gate::authorize('delete', $file);
            $file->delete();

            return $file->path;
        }, attempts: 3);

        if (! Storage::disk('local')->delete($path)) {
            report(new \RuntimeException('La suppression d’un fichier privé a échoué.'));
        }

        return response()->noContent();
    }

    private function ticket(Request $request, string $id, bool $lock = false): Ticket
    {
        $query = Ticket::visibleTo($request->user());
        if ($lock) {
            $query->lockForUpdate();
        }
        $ticket = $query->findOrFail($id);
        Gate::authorize('view', $ticket);

        return $ticket;
    }

    private function visibleAttachments(Request $request, Ticket $ticket): HasMany
    {
        $relation = $ticket->attachments();
        $relation->where(function ($query) use ($request, $ticket) {
            $query->whereNull('comment_id')->orWhereHas('comment', function ($comments) use ($request, $ticket) {
                $comments->withoutTrashed()->where('ticket_id', $ticket->id);
                if ($request->user()->isClient()) {
                    $comments->public();
                }
            });
        });

        return $relation;
    }
}
