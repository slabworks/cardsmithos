<?php

namespace App\Http\Requests;

use App\Enums\Tcg;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SignWaiverRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'signer_name' => ['required', 'string', 'max:255'],
            'signer_email' => ['required', 'email', 'max:255'],
            'agreed' => ['accepted'],
            'cards' => ['sometimes', 'array', 'list', 'max:100'],
            'cards.*' => ['array:catalog_card_id,card_name,tcg,collector_number,set_name,notes'],
            'cards.*.catalog_card_id' => ['nullable', 'integer', 'exists:catalog_cards,id'],
            'cards.*.card_name' => ['required', 'string', 'max:255'],
            'cards.*.tcg' => ['required', Rule::enum(Tcg::class)],
            'cards.*.collector_number' => ['nullable', 'string', 'max:255'],
            'cards.*.set_name' => ['nullable', 'string', 'max:255'],
            'cards.*.notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cards.*.card_name.required' => 'Enter a card name.',
            'agreed.accepted' => 'You must agree to the waiver terms to continue.',
        ];
    }
}
