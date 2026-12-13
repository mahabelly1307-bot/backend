<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'title' => $this->title,
            'description' => $this->when(! $request->routeIs('tickets.index'), fn () => $this->description),
            'resolution' => $this->when(! $request->routeIs('tickets.index', 'tickets.store'), fn () => $this->resolution),
            'category' => $this->category->only(['id', 'name', 'color']),
            'priority' => $this->priority->only(['id', 'name', 'slug', 'color']),
            'status' => $this->status->only(['id', 'name', 'slug', 'color']),
            'department' => $this->department?->only(['id', 'name']),
            'technician' => $this->activeAssignment?->technician?->only(['id', 'name']),
            'first_response_at' => $this->first_response_at?->toISOString(),
            'resolved_at' => $this->resolved_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
            'first_response_due_at' => $this->first_response_due_at?->toISOString(),
            'due_at' => $this->due_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
