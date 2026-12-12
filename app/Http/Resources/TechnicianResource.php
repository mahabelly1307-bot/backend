<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TechnicianResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar' => $this->avatar,
            'is_active' => $this->is_active,

            'department' => $this->whenLoaded(
                'department',
                fn () => [
                    'id' => $this->department->id,
                    'name' => $this->department->name,
                ]
            ),

            'specialties' => $this->whenLoaded(
                'specialties',
                fn () => $this->specialties->map(fn ($category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                ])
            ),

            'active_assignments' => (int) $this->active_assignments_count,

            'resolved_tickets' => (int) $this->resolved_tickets_count,

            'total_ratings' => (int) $this->ratings_received_count,

            'average_rating' =>
                $this->ratings_received_avg_score === null
                    ? null
                    : round(
                        (float) $this->ratings_received_avg_score,
                        2
                    ),
        ];
    }
}