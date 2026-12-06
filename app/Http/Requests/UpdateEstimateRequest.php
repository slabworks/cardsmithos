<?php

namespace App\Http\Requests;

use App\Enums\Tcg;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEstimateRequest extends FormRequest
{
    /**
     * @return list<array{id: int|null, catalog_card_id: int|null, name: string, tcg: string, collector_number: string|null, set_name: string|null, repair_notes: string|null, fee: string}>
     */
    public function items(): array
    {
        $items = $this->validated('items');

        if (! is_array($items)) {
            return [];
        }

        $rows = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $catalogCardId = $item['catalog_card_id'] ?? null;
            $title = $item['card_title'] ?? $item['name'] ?? null;

            $rows[] = [
                'id' => is_numeric($item['id'] ?? null) ? (int) $item['id'] : null,
                'catalog_card_id' => is_numeric($catalogCardId) ? (int) $catalogCardId : null,
                'name' => is_string($title) ? $title : '',
                'tcg' => is_string($item['tcg'] ?? null) ? $item['tcg'] : '',
                'collector_number' => is_string($item['collector_number'] ?? null) ? $item['collector_number'] : null,
                'set_name' => is_string($item['set_name'] ?? null) ? $item['set_name'] : null,
                'repair_notes' => is_string($item['repair_notes'] ?? null) ? $item['repair_notes'] : null,
                'fee' => is_scalar($item['fee'] ?? null) ? (string) $item['fee'] : '0',
            ];
        }

        return $rows;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'items' => ['present', 'array', 'max:100'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.catalog_card_id' => ['nullable', 'integer', 'exists:catalog_cards,id'],
            'items.*.card_title' => ['required_without:items.*.name', 'string', 'max:255'],
            'items.*.name' => ['required_without:items.*.card_title', 'string', 'max:255'],
            'items.*.tcg' => ['required', Rule::enum(Tcg::class)],
            'items.*.collector_number' => ['nullable', 'string', 'max:255'],
            'items.*.set_name' => ['nullable', 'string', 'max:255'],
            'items.*.repair_notes' => ['nullable', 'string', 'max:5000'],
            'items.*.fee' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ];
    }
}
