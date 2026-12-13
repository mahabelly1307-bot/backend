<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Ticket;
use App\Services\TicketWorkflow;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function __construct(private TicketWorkflow $workflow) {}

    public function index(Request $request, string $ticket): AnonymousResourceCollection
    {
        $model = $this->findTicket($request, $ticket);
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return CommentResource::collection(
            $this->comments($request, $model)
                ->with('user:id,name')
                ->oldest()->orderBy('id')
                ->paginate($request->integer('per_page', 20))
                ->withQueryString()
        );
    }

    public function store(Request $request, string $ticket): JsonResponse
    {
        $comment = DB::transaction(function () use ($request, $ticket) {
            $model = $this->findTicket($request, $ticket, lock: true);
            Gate::authorize('create', [Comment::class, $model]);

            $data = $request->validate([
                'content' => ['required', 'string', 'max:10000'],
                'is_internal' => ['sometimes', 'boolean'],
            ], ['content.required' => 'Le message est obligatoire.']);

            $internal = $request->boolean('is_internal');
            if ($internal) {
                Gate::authorize('createInternal', [Comment::class, $model]);
            }

            $actor = $request->user();
            $comment = $model->comments()->create([
                'user_id' => $actor->id,
                'content' => $data['content'],
                'is_internal' => $internal,
            ]);

            if (! $internal && ! $actor->isClient() && $model->first_response_at === null) {
                $model->update(['first_response_at' => $comment->created_at]);
            }

            $this->record($request, $model, $comment, 'created');

            return $comment->load('user:id,name');
        }, attempts: 3);

        return (new CommentResource($comment))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $ticket, string $comment): CommentResource
    {
        $model = $this->findTicket($request, $ticket);
        $message = $this->findComment($request, $model, $comment);
        Gate::authorize('view', $message);

        return new CommentResource($message->load('user:id,name'));
    }

    public function update(Request $request, string $ticket, string $comment): CommentResource
    {
        $message = DB::transaction(function () use ($request, $ticket, $comment) {
            $model = $this->findTicket($request, $ticket, lock: true);
            $message = $this->findComment($request, $model, $comment, lock: true);
            Gate::authorize('update', $message);

            $data = $request->validate([
                'content' => ['required', 'string', 'max:10000'],
                'is_internal' => ['missing'],
            ], [
                'content.required' => 'Le message est obligatoire.',
                'is_internal.missing' => 'La visibilité du message ne peut pas être modifiée.',
            ]);

            $message->fill(['content' => $data['content']]);
            if ($message->isDirty('content')) {
                $message->save();
                $this->record($request, $model, $message, 'updated');
            }

            return $message->load('user:id,name');
        }, attempts: 3);

        return new CommentResource($message);
    }

    public function destroy(Request $request, string $ticket, string $comment): Response
    {
        DB::transaction(function () use ($request, $ticket, $comment) {
            $model = $this->findTicket($request, $ticket, lock: true);
            $message = $this->findComment($request, $model, $comment, lock: true);
            Gate::authorize('delete', $message);

            $message->delete();
            $this->record($request, $model, $message, 'deleted');
        }, attempts: 3);

        return response()->noContent();
    }

    private function findTicket(Request $request, string $id, bool $lock = false): Ticket
    {
        $query = Ticket::visibleTo($request->user());
        if ($lock) {
            $query->lockForUpdate();
        }

        $ticket = $query->findOrFail($id);
        Gate::authorize('view', $ticket);

        return $ticket;
    }

    /** @return HasMany<Comment, Ticket> */
    private function comments(Request $request, Ticket $ticket): HasMany
    {
        $query = $ticket->comments();
        if ($request->user()->isClient()) {
            $query->public();
        }

        return $query;
    }

    private function findComment(Request $request, Ticket $ticket, string $id, bool $lock = false): Comment
    {
        $query = $this->comments($request, $ticket);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($id)->setRelation('ticket', $ticket);
    }

    private function record(Request $request, Ticket $ticket, Comment $comment, string $verb): void
    {
        $action = $comment->is_internal ? 'comment.internal_'.$verb : 'comment.'.$verb;
        $description = match ($verb) {
            'created' => $comment->is_internal ? 'Note interne ajoutée.' : 'Commentaire ajouté.',
            'updated' => $comment->is_internal ? 'Note interne modifiée.' : 'Commentaire modifié.',
            'deleted' => $comment->is_internal ? 'Note interne supprimée.' : 'Commentaire supprimé.',
        };
        $metadata = ['comment_id' => $comment->id];

        $this->workflow->record(
            $ticket, $request->user(), $request->ip(), $action,
            $verb === 'deleted' ? $metadata : null,
            $verb === 'deleted' ? null : $metadata,
            $description,
        );
    }
}
