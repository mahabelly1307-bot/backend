<?php

namespace App\Http\Requests\User;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge([
                'email' => strtolower(trim($this->email)),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],

            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'password' => [
                'required',
                'confirmed',
                'max:72',
                Password::min(8)
                    ->mixedCase()
                    ->numbers()
                    ->symbols(),
            ],

            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],

            'role_id' => [
                'required',
                'integer',
                'exists:roles,id',
            ],

            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')
                    ->where('is_active', true),
            ],

            'is_active' => [
                'sometimes',
                'boolean',
            ],
            'category_ids' => ['sometimes', 'array', 'list', 'min:1'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists('categories', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'category_ids.min' => 'Choisissez au moins une spécialité.',
            'category_ids.*.exists' => 'Choisissez uniquement des spécialités actives.',
        ];
    }
}
