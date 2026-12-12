<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SlaPolicyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'priority_id' => $this->priority_id,
            'name' => $this->name,

            'response_minutes' => $this->response_minutes,
            'resolution_minutes' => $this->resolution_minutes,

            'response_hours' => round(
                $this->response_minutes / 60,
                2
            ),

            'resolution_hours' => round(
                $this->resolution_minutes / 60,
                2
            ),

            'is_active' => $this->is_active,

            'priority' => $this->whenLoaded(
                'priority',
                fn () => [
                    'id' => $this->priority->id,
                    'name' => $this->priority->name,
                    'slug' => $this->priority->slug,
                    'color' => $this->priority->color,
                ]
            ),
        ];
    }
}