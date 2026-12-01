<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreInvoiceRequest extends FormRequest
{
    /** @return array<array-key, array{description: string, quantity: float, unit_price: float}> */
    public function items(): array
    {
        $items = $this->validated('items');
        $lines = [];

        foreach (is_array($items) ? $items : [] as $key => $item) {
            if (! is_array($item) || ! is_string($item['description'] ?? null)
                || ! is_numeric($item['quantity'] ?? null) || ! is_numeric($item['unit_price'] ?? null)) {
                continue;
            }

            $lines[$key] = [
                'description' => $item['description'],
                'quantity' => (float) $item['quantity'],
                'unit_price' => (float) $item['unit_price'],
            ];
        }

        return $lines;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'invoice_number' => ['nullable', 'string', 'max:50'],
            'issued_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0', 'max:100000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'shipping' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'packaging' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'handling' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items.*.description' => 'line item description',
            'items.*.quantity' => 'line item quantity',
            'items.*.unit_price' => 'line item price',
        ];
    }
}
