<?php

namespace App\Http\Requests;

use App\Enums\CustomerCardStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Enum;

class UpdateCardRequest extends StoreCardRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'customer_status' => ['nullable', new Enum(CustomerCardStatus::class)],
            'customer_steps_taken' => ['nullable', 'string', 'max:10000'],
            'customer_discussion' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
