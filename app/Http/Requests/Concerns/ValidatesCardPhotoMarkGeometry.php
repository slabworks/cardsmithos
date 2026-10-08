<?php

namespace App\Http\Requests\Concerns;

use App\Enums\CardPhotoMarkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * @mixin FormRequest
 */
trait ValidatesCardPhotoMarkGeometry
{
    /**
     * @return array<string, mixed>
     */
    protected function geometryRules(CardPhotoMarkType $type, bool $required): array
    {
        $presence = $required ? 'required' : 'required_with:geometry';

        $rules = [
            'geometry' => [$required ? 'required' : 'sometimes', 'array'],
        ];

        $keys = match ($type) {
            CardPhotoMarkType::Circle => ['x', 'y', 'width', 'height'],
            CardPhotoMarkType::Arrow => ['x1', 'y1', 'x2', 'y2'],
            CardPhotoMarkType::Text => ['x', 'y'],
        };

        foreach ($keys as $key) {
            $rules["geometry.{$key}"] = [$presence, 'numeric', 'between:0,1'];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('label') && is_string($this->input('label'))) {
            $this->merge([
                'label' => trim($this->string('label')->toString()),
            ]);
        }
    }

    /**
     * @return array{x: float, y: float, width: float, height: float}|array{x1: float, y1: float, x2: float, y2: float}|array{x: float, y: float}
     */
    public function normalizedGeometry(CardPhotoMarkType $type): array
    {
        return match ($type) {
            CardPhotoMarkType::Circle => $this->normalizedBox(),
            CardPhotoMarkType::Arrow => [
                'x1' => $this->fraction('geometry.x1'),
                'y1' => $this->fraction('geometry.y1'),
                'x2' => $this->fraction('geometry.x2'),
                'y2' => $this->fraction('geometry.y2'),
            ],
            CardPhotoMarkType::Text => [
                'x' => $this->fraction('geometry.x'),
                'y' => $this->fraction('geometry.y'),
            ],
        };
    }

    protected function rejectTinyGeometry(Validator $validator, CardPhotoMarkType $type): void
    {
        if ($validator->errors()->isNotEmpty() || ! $this->exists('geometry')) {
            return;
        }

        $message = match ($type) {
            CardPhotoMarkType::Circle => $this->circleTooSmallMessage(),
            CardPhotoMarkType::Arrow => $this->arrowTooShortMessage(),
            CardPhotoMarkType::Text => null,
        };

        if ($message !== null) {
            $validator->errors()->add('geometry', $message);
        }
    }

    private function circleTooSmallMessage(): ?string
    {
        $geometry = $this->normalizedBox();

        if ($geometry['width'] < 0.01 || $geometry['height'] < 0.01) {
            return 'Draw a larger circle around the issue.';
        }

        return null;
    }

    private function arrowTooShortMessage(): ?string
    {
        $x1 = $this->fraction('geometry.x1');
        $y1 = $this->fraction('geometry.y1');
        $x2 = $this->fraction('geometry.x2');
        $y2 = $this->fraction('geometry.y2');

        if (hypot($x2 - $x1, $y2 - $y1) < 0.02) {
            return 'Draw a longer arrow.';
        }

        return null;
    }

    /**
     * @return array{x: float, y: float, width: float, height: float}
     */
    private function normalizedBox(): array
    {
        $x = $this->fraction('geometry.x');
        $y = $this->fraction('geometry.y');
        $width = $this->fraction('geometry.width');
        $height = $this->fraction('geometry.height');

        if ($x + $width > 1) {
            $width = round(1 - $x, 4);
        }

        if ($y + $height > 1) {
            $height = round(1 - $y, 4);
        }

        return [
            'x' => $x,
            'y' => $y,
            'width' => $width,
            'height' => $height,
        ];
    }

    private function fraction(string $key): float
    {
        return round(min(1, max(0, (float) $this->input($key))), 4);
    }
}
