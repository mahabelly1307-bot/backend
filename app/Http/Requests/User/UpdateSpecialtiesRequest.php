<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSpecialtiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(
            'update',
            $this->route('user')
        ) ?? false;
    }

    public function rules(): array
    {
        return [
            'category_ids' => [
                'present',
                'array',
            ],

            'category_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('categories', 'id')
                    ->where('is_active', true)->whereNull('deleted_at'),
            ],
        ];
    }
}
