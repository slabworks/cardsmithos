<?php

namespace App\Http\Requests;

use App\Enums\CustomerPhotoKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Enum;

class StoreCardCustomerPhotoRequest extends StoreCardPhotoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'kind' => ['required', new Enum(CustomerPhotoKind::class)],
        ];
    }
}
