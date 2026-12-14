<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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

            'account_type' => ['sometimes', 'in:individual,company'],
            'company_name' => ['required_if:account_type,company', 'prohibited_if:account_type,individual', 'nullable', 'string', 'max:150', 'unique:companies,name'],
            'department_name' => [Rule::prohibitedIf(fn () => !$this->filled('company_name')), 'nullable', 'string', 'max:150'],
            'company_id' => ['prohibited'],
            'department_id' => ['prohibited'],
            'role_id' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom complet est obligatoire.',

            'email.required' => 'L’adresse email est obligatoire.',

            'email.email' => 'L’adresse email est invalide.',

            'email.unique' => 'Cette adresse email est déjà utilisée.',

            'password.required' => 'Le mot de passe est obligatoire.',

            'password.confirmed' => 'Les mots de passe ne correspondent pas.',

            'role_id.prohibited' => 'Vous ne pouvez pas choisir votre rôle.',
            'company_name.required' => 'Le nom de l’entreprise est obligatoire.',
            'company_name.unique' => 'Cette entreprise existe déjà. Demandez à votre administrateur SupportDesk de créer votre compte.',
        ];
    }
}
