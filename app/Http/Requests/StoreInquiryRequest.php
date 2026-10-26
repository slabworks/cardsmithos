<?php

namespace App\Http\Requests;

use App\Enums\Tcg;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInquiryRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'instagram_handle' => ['nullable', 'string', 'max:30', 'regex:/^@?[A-Za-z0-9_.]+$/'],
            'cards' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'cards.*' => ['array:catalog_card_id,name,tcg,collector_number,set_name,notes,photos'],
            'cards.*.catalog_card_id' => ['nullable', 'integer', 'exists:catalog_cards,id'],
            'cards.*.name' => ['required', 'string', 'max:255'],
            'cards.*.tcg' => ['required', Rule::enum(Tcg::class)],
            'cards.*.collector_number' => ['nullable', 'string', 'max:255'],
            'cards.*.set_name' => ['nullable', 'string', 'max:255'],
            'cards.*.notes' => ['nullable', 'string', 'max:2000'],
            'cards.*.photos' => ['sometimes', 'array', 'list', 'max:6'],
            'cards.*.photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
