<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TechnicianResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TechnicianController extends Controller
{
    private function query()
    {
        return User::technicians()
            ->with(['department', 'specialties'])
            ->withCount([
                'activeAssignments',
                'resolvedTickets',
                'ratingsReceived',
            ])
            ->withAvg('ratingsReceived', 'score');
    }

    public function index(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'include_inactive' => ['nullable', 'boolean'],
        ]);

        $includeInactive = $request->boolean('include_inactive');
        abort_if($includeInactive && !$request->user()->isAdmin(), 403);
        $query = $this->query();
        if (!$includeInactive) {
            $query->active();
        }

        if ($request->filled('search')) {
            $query->where(
                'name',
                'like',
                '%' . $request->search . '%'
            );
        }

        if ($request->filled('category_id')) {
            $query->whereHas('specialties', function ($q) use ($request) {
                $q->where('categories.id', $request->category_id);
            });
        }

        return TechnicianResource::collection(
            $query->orderBy('active_assignments_count')
                ->orderBy('name')
                ->orderBy('id')
                ->paginate($request->integer('per_page', 15))
                ->withQueryString()
        );
    }

    public function show(Request $request, int $id)
    {
        $actor = $request->user();

        abort_unless(
            $actor->hasAnyRole(['admin', 'manager'])
            || ($actor->isTechnician() && $actor->id === $id),
            403
        );

        return new TechnicianResource(
            $this->query()->findOrFail($id)
        );
    }
}
