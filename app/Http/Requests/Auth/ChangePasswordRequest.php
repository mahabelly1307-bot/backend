<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'current_password' => [
                'required',
                'string',
                'current_password',
            ],

            'password' => [
                'required',
                'confirmed',
                'different:current_password',
                'max:72',
                Password::min(8)
                    ->mixedCase()
                    ->numbers()
                    ->symbols(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' =>
                'Le mot de passe actuel est incorrect.',

            'password.different' =>
                'Le nouveau mot de passe doit être différent.',

            'password.confirmed' =>
                'La confirmation du mot de passe est incorrecte.',
        ];
    }
}