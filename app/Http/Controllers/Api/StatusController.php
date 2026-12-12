<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Status\UpdateStatusRequest;
use App\Http\Resources\StatusResource;
use App\Models\Status;
use Illuminate\Support\Facades\Gate;

class StatusController extends Controller
{
    public function index()
    {
        Gate::authorize('viewAny', Status::class);

        return StatusResource::collection(
            Status::orderBy('id')->get()
        );
    }

    public function show(Status $status)
    {
        Gate::authorize('view', $status);

        return new StatusResource($status);
    }

    public function update(
        UpdateStatusRequest $request,
        Status $status
    ) {
        $status->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Statut modifié avec succès.',
            'status' => new StatusResource($status),
        ]);
    }
}