<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SlaPolicy\UpdateSlaPolicyRequest;
use App\Http\Resources\SlaPolicyResource;
use App\Models\SlaPolicy;
use Illuminate\Support\Facades\Gate;

class SlaPolicyController extends Controller
{
    public function index()
    {
        Gate::authorize('viewAny', SlaPolicy::class);

        return SlaPolicyResource::collection(
            SlaPolicy::with('priority')
                ->orderBy('priority_id')
                ->get()
        );
    }

    public function show(SlaPolicy $slaPolicy)
    {
        Gate::authorize('view', $slaPolicy);

        return new SlaPolicyResource(
            $slaPolicy->load('priority')
        );
    }

    public function update(
        UpdateSlaPolicyRequest $request,
        SlaPolicy $slaPolicy
    ) {
        $slaPolicy->update(
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Politique SLA modifiée avec succès.',
            'sla_policy' => new SlaPolicyResource(
                $slaPolicy->load('priority')
            ),
        ]);
    }
}