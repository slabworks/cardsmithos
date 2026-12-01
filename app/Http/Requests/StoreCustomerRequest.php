<?php

namespace App\Http\Requests;

use App\Enums\CustomerPlatform;
use App\Enums\ReferralSource;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreCustomerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'platform' => ['nullable', new Enum(CustomerPlatform::class)],
            'handle' => ['nullable', 'string', 'max:255'],
            'referral_source' => ['nullable', new Enum(ReferralSource::class)],
            'address_line' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:100'],
            'address_region' => ['nullable', 'string', 'max:100'],
            'address_postal_code' => ['nullable', 'string', 'max:20'],
            'address_country' => ['nullable', 'string', 'size:2', 'alpha'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $country = $this->input('address_country');

        $this->merge([
            'address_country' => is_string($country) ? strtoupper($country) : $country,
        ]);
    }
}
