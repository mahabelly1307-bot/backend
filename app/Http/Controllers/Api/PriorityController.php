<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Priority\UpdatePriorityRequest;
use App\Http\Resources\PriorityResource;
use App\Models\Priority;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PriorityController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Priority::class);

        $query = Priority::query();

        if ($request->user()->hasAnyRole([
            'admin',
            'manager',
            'technician',
        ])) {
            $query->with('slaPolicy');
        }

        return PriorityResource::collection(
            $query->orderBy('level')->get()
        );
    }

    public function show(Request $request, Priority $priority)
    {
        Gate::authorize('view', $priority);

        if ($request->user()->hasAnyRole([
            'admin',
            'manager',
            'technician',
        ])) {
            $priority->load('slaPolicy');
        }

        return new PriorityResource($priority);
    }

    public function update(
        UpdatePriorityRequest $request,
        Priority $priority
    ) {
        $priority->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Priorité modifiée avec succès.',
            'priority' => new PriorityResource($priority),
        ]);
    }
}