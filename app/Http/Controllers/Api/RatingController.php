<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rating;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\TicketNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RatingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Rating::class);

        return response()->json($this->visible($request)->with('ticket:id,reference,title')->latest()->orderByDesc('id')->paginate(20));
    }

    public function statistics(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Rating::class);
        $query = $this->visible($request);

        return response()->json([
            'count' => (clone $query)->count(),
            'average' => (clone $query)->avg('score'),
            'satisfaction' => $query->selectRaw('resolution_status, COUNT(*) AS total')->groupBy('resolution_status')->pluck('total', 'resolution_status'),
        ]);
    }

    public function show(Request $request, string $ticket): JsonResponse
    {
        $rating = $this->visible($request)->where('ticket_id', $ticket)->firstOrFail();
        Gate::authorize('view', $rating);

        return response()->json(['data' => $rating]);
    }

    public function store(Request $request, string $ticket): JsonResponse
    {
        $rating = DB::transaction(function () use ($request, $ticket) {
            $model = Ticket::visibleTo($request->user())->lockForUpdate()->findOrFail($ticket);
            Gate::authorize('create', [Rating::class, $model]);

            $rating = $model->rating()->create($this->validated($request) + [
                'user_id' => $request->user()->id, 'technician_id' => $model->resolved_by,
            ])->refresh();

            if ((float) $rating->score <= (float) Setting::getValue('low_rating_threshold', 2)) {
                app(TicketNotifications::class)->send($model, 'rating.low', $request->user()->id);
            }

            return $rating;
        }, attempts: 3);

        return response()->json(['data' => $rating], 201);
    }

    public function update(Request $request, string $ticket): JsonResponse
    {
        $rating = DB::transaction(function () use ($request, $ticket) {
            $model = Ticket::visibleTo($request->user())->lockForUpdate()->findOrFail($ticket);
            $rating = $model->rating()->lockForUpdate()->firstOrFail()->setRelation('ticket', $model);
            Gate::authorize('update', $rating);
            $rating->update($this->validated($request));

            return $rating->refresh()->unsetRelation('ticket');
        }, attempts: 3);

        return response()->json(['data' => $rating]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'quality_score' => ['required', 'integer', 'between:1,5'],
            'speed_score' => ['required', 'integer', 'between:1,5'],
            'communication_score' => ['required', 'integer', 'between:1,5'],
            'professionalism_score' => ['required', 'integer', 'between:1,5'],
            'resolution_status' => ['required', 'in:yes,partial,no'],
            'feedback' => ['nullable', 'string', 'max:4000'],
        ]);
    }

    private function visible(Request $request): Builder
    {
        $user = $request->user();
        $query = Rating::whereHas('ticket', fn ($tickets) => $tickets->withoutTrashed());

        return match (true) {
            $user->isClient() => $query->where('user_id', $user->id),
            $user->isTechnician() => $query->forTechnician($user->id),
            default => $query,
        };
    }
}
