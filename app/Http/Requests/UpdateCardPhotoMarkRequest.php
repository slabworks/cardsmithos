<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesCardPhotoMarkGeometry;
use App\Models\CardPhotoMark;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCardPhotoMarkRequest extends FormRequest
{
    use ValidatesCardPhotoMarkGeometry;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:120'],
            'completed' => ['sometimes', 'boolean'],
            ...$this->geometryRules($this->mark()->type, required: false),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->rejectTinyGeometry($validator, $this->mark()->type);
        });
    }

    /**
     * @return array{x: float, y: float, width: float, height: float}|array{x1: float, y1: float, x2: float, y2: float}|array{x: float, y: float}
     */
    public function markGeometry(): array
    {
        return $this->normalizedGeometry($this->mark()->type);
    }

    private function mark(): CardPhotoMark
    {
        /** @var CardPhotoMark $mark */
        $mark = $this->route('mark');

        return $mark;
    }
}
