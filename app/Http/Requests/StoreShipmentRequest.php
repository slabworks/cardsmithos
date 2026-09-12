<?php

namespace App\Http\Requests;

use App\Enums\ShipmentCarrier;
use App\Enums\ShipmentDirection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreShipmentRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', new Enum(ShipmentDirection::class)],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'shipped_at' => ['nullable', 'date'],
            'carrier' => ['nullable', new Enum(ShipmentCarrier::class)],
            'reference' => ['nullable', 'string', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:100'],
            'address_region' => ['nullable', 'string', 'max:100'],
            'address_postal_code' => ['nullable', 'string', 'max:20'],
            'address_country' => ['nullable', 'string', 'size:2', 'alpha'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => $this->filled('amount') ? $this->input('amount') : 0,
            'address_country' => $this->filled('address_country') ? strtoupper((string) $this->input('address_country')) : null,
        ]);

        if ($this->has('carrier') && ! $this->filled('carrier')) {
            $this->merge(['carrier' => null]);
        }
    }

    /**
     * True when no address field was provided, so the customer's address should be used.
     */
    public function hasNoAddress(): bool
    {
        return collect(['address_line', 'address_city', 'address_region', 'address_postal_code', 'address_country'])
            ->every(fn (string $field) => ! $this->filled($field));
    }
}
