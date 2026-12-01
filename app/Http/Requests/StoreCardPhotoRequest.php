<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StoreCardPhotoRequest extends FormRequest
{
    /** @return list<string> */
    public function uploadIds(): array
    {
        $ids = $this->validated('upload_ids', []);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'upload_ids' => ['sometimes', 'array', 'list', 'size:'.count((array) $this->file('photos', []))],
            'upload_ids.*' => ['required', 'string', 'regex:/\A[0-9a-f]{32}\z/', 'distinct:strict'],
            'photos.*' => [
                'required',
                File::types(['jpg', 'jpeg', 'png', 'webp', 'heic'])->max(10 * 1024),
            ],
        ];
    }
}
