<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateShopWaiverRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'waiver_agreement_text' => ['required', 'string', 'max:50000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $text = $this->input('waiver_agreement_text');
        if (is_string($text)) {
            $this->merge(['waiver_agreement_text' => str_replace(["\r\n", "\r"], "\n", $text)]);
        }
    }
}
