<?php

namespace App\Http\Requests;

use App\Enums\CustomerPhotoKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\File;

class StoreCardCustomerPhotoRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', new Enum(CustomerPhotoKind::class)],
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => [
                'required',
                File::types(['jpg', 'jpeg', 'png', 'webp', 'heic'])->max(10 * 1024),
            ],
        ];
    }
}
