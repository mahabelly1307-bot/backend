<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar' => $this->avatar,
            'is_active' => $this->is_active,
            'company_id' => $this->company_id,
            'company' => $this->whenLoaded('company', fn () => $this->company->only(['id', 'name'])),

            'role' => $this->whenLoaded('role', fn () => [
                'id' => $this->role->id,
                'name' => $this->role->name,
                'slug' => $this->role->slug,
            ]),

            'department' => $this->role?->slug === 'client' ? null : $this->whenLoaded(
                'department',
                fn () => [
                    'id' => $this->department->id,
                    'name' => $this->department->name,
                    'company_id' => $this->department->company_id,
                    'company' => $this->department->relationLoaded('company')
                        ? $this->department->company?->only(['id', 'name'])
                        : null,
                ]
            ),

            'email_verified_at' =>
                $this->email_verified_at?->toISOString(),

            'created_at' =>
                $this->created_at?->toISOString(),

            'specialties' => $this->whenLoaded(
    'specialties',
    fn () => $this->specialties->map(fn ($category) => [
        'id' => $category->id,
        'name' => $category->name,
        'color' => $category->color,
        'icon' => $category->icon,
    ])
),

'deleted_at' => $this->deleted_at?->toISOString(),
'etatSup' => (int) $this->resource->trashed(),

'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
