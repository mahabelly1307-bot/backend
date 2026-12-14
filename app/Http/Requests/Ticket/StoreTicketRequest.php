<?php

namespace App\Http\Requests\Ticket;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public const CONTACT_PHONE_RULES = [
        'bail', 'required', 'string', 'max:32',
        'regex:/\A(?:\+|00)?(?:[ .()\x{00A0}\x{202F}\-]*[0-9]){7,15}[ .()\x{00A0}\x{202F}\-]*\z/u',
    ];

    public const CONTACT_PHONE_MESSAGES = [
        'contact_phone.required' => 'Le numéro de téléphone de contact est obligatoire.',
        'contact_phone.regex' => 'Saisissez un numéro de téléphone valide, par exemple +212 6 12 34 56 78.',
    ];

    public function authorize(): bool
    {
        return $this->user()->can('create', Ticket::class);
    }

    public function rules(): array
    {
        return [
            'client_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'contact_phone' => self::CONTACT_PHONE_RULES,
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'priority_id' => ['required', 'integer', Rule::exists('priorities', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Le titre est obligatoire.',
            'description.required' => 'La description est obligatoire.',
            ...self::CONTACT_PHONE_MESSAGES,
            'category_id.required' => 'Choisissez une catégorie.',
            'category_id.exists' => 'Choisissez une catégorie active.',
            'priority_id.required' => 'Choisissez une priorité.',
            'priority_id.exists' => 'Cette priorité est indisponible.',
            'department_id.exists' => 'Choisissez un département actif.',
        ];
    }
}
