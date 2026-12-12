<?php

namespace App\Http\Requests\SlaPolicy;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSlaPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(
            'update',
            $this->route('slaPolicy')
        );
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'response_minutes' => [
                'required',
                'integer',
                'min:1',
                'max:525600',
            ],

            'resolution_minutes' => [
                'required',
                'integer',
                'gte:response_minutes',
                'max:525600',
            ],

            'is_active' => [
                'required',
                'boolean',
            ],

            'priority_id' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'resolution_minutes.gte' =>
                'Le délai de résolution doit être supérieur ou égal au délai de réponse.',
        ];
    }
}