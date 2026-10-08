<?php

namespace App\Http\Requests;

use App\Enums\CardPhotoMarkType;
use App\Http\Requests\Concerns\ValidatesCardPhotoMarkGeometry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class StoreCardPhotoMarkRequest extends FormRequest
{
    use ValidatesCardPhotoMarkGeometry;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = CardPhotoMarkType::tryFrom($this->string('type')->toString());

        return [
            'type' => ['required', new Enum(CardPhotoMarkType::class)],
            'label' => ['required', 'string', 'max:120'],
            ...($type === null
                ? ['geometry' => ['required', 'array']]
                : $this->geometryRules($type, required: true)),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = CardPhotoMarkType::tryFrom($this->string('type')->toString());

            if ($type === null) {
                return;
            }

            $this->rejectTinyGeometry($validator, $type);
        });
    }

    /**
     * @return array{x: float, y: float, width: float, height: float}|array{x1: float, y1: float, x2: float, y2: float}|array{x: float, y: float}
     */
    public function markGeometry(): array
    {
        return $this->normalizedGeometry(CardPhotoMarkType::from($this->string('type')->toString()));
    }
}
