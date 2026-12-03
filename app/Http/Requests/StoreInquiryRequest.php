<?php

namespace App\Http\Requests;

use App\Enums\CardIssue;
use App\Enums\Tcg;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInquiryRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'in_person_drop_off' => ['sometimes', 'boolean'],
            'cards' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'cards.*' => ['array:catalog_card_id,card_name,tcg,collector_number,set_name,notes,issues,photos,photo_annotations'],
            'cards.*.catalog_card_id' => ['nullable', 'integer', 'exists:catalog_cards,id'],
            'cards.*.card_name' => ['required', 'string', 'max:255'],
            'cards.*.tcg' => ['required', Rule::enum(Tcg::class)],
            'cards.*.collector_number' => ['nullable', 'string', 'max:255'],
            'cards.*.set_name' => ['nullable', 'string', 'max:255'],
            'cards.*.issues' => ['required', 'array', 'list', 'min:1', 'max:'.count(CardIssue::cases())],
            'cards.*.issues.*' => ['required', Rule::enum(CardIssue::class)],
            'cards.*.notes' => ['nullable', 'string', 'max:2000'],
            'cards.*.photo_annotations' => ['sometimes', 'array', 'max:6'],
            'cards.*.photo_annotations.*' => ['array', 'list', 'max:30'],
            'cards.*.photo_annotations.*.*' => ['array:x,y,label'],
            'cards.*.photo_annotations.*.*.x' => ['required', 'numeric', 'between:0,1'],
            'cards.*.photo_annotations.*.*.y' => ['required', 'numeric', 'between:0,1'],
            'cards.*.photo_annotations.*.*.label' => ['required', 'string', 'max:255'],
            'cards.*.photos' => ['sometimes', 'array', 'list', 'max:6'],
            'cards.*.photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'cards.*.card_name.required' => 'Enter a card name.',
            'cards.*.issues.required' => 'Select at least one issue for each card.',
            'cards.*.issues.min' => 'Select at least one issue for each card.',
            'cards.*.issues.*.enum' => 'Select a listed card issue.',
        ];
    }

    /** @return list<array{x: float, y: float, label: string}> */
    public function photoAnnotations(int $cardIndex, int $photoIndex): array
    {
        $marks = $this->validated("cards.{$cardIndex}.photo_annotations.{$photoIndex}", []);
        $annotations = [];

        foreach (is_array($marks) ? $marks : [] as $mark) {
            if (is_array($mark) && is_numeric($mark['x'] ?? null) && is_numeric($mark['y'] ?? null) && is_string($mark['label'] ?? null)) {
                $annotations[] = [
                    'x' => (float) $mark['x'],
                    'y' => (float) $mark['y'],
                    'label' => $mark['label'],
                ];
            }
        }

        return $annotations;
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->array('cards') as $cardIndex => $card) {
                if (! is_array($card) || ! is_array($card['issues'] ?? null)) {
                    continue;
                }
                $issues = array_filter($card['issues'], is_string(...));
                if (count($issues) !== count(array_unique($issues))) {
                    $validator->errors()->add("cards.{$cardIndex}.issues", 'Select each issue only once.');
                }
                if (in_array(CardIssue::Other->value, $issues, true) && blank($card['notes'] ?? null)) {
                    $validator->errors()->add("cards.{$cardIndex}.notes", 'Describe the other issue with this card.');
                }
                $annotations = $card['photo_annotations'] ?? [];
                foreach (is_array($annotations) ? array_keys($annotations) : [] as $photoIndex) {
                    if (! ctype_digit((string) $photoIndex) || ! $this->hasFile("cards.{$cardIndex}.photos.{$photoIndex}")) {
                        $validator->errors()->add("cards.{$cardIndex}.photo_annotations.{$photoIndex}", 'Damage pins must belong to an uploaded photo.');
                    }
                }
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
