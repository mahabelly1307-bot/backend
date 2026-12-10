<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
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

            'role_id' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' =>
                'Le nom complet est obligatoire.',

            'email.required' =>
                'L’adresse email est obligatoire.',

            'email.email' =>
                'L’adresse email est invalide.',

            'email.unique' =>
                'Cette adresse email est déjà utilisée.',

            'password.required' =>
                'Le mot de passe est obligatoire.',

            'password.confirmed' =>
                'Les mots de passe ne correspondent pas.',

            'role_id.prohibited' =>
                'Vous ne pouvez pas choisir votre rôle.',
        ];
    }
}