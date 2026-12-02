<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class UpdateBusinessSettingsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Team $team */
        $team = $this->route('current_team');

        return [
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
            'remove_logo' => ['sometimes', 'boolean'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'store_slug' => [
                'nullable',
                'string',
                'min:3',
                'max:63',
                'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
                Rule::unique('business_settings', 'store_slug')->ignore($team->businessSettings?->id),
            ],
            'bio' => ['nullable', 'string', 'max:2000'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'default_fixed_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['required', new Enum(Currency::class)],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'instagram_handle' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._]+$/'],
            'tiktok_handle' => ['nullable', 'string', 'max:24', 'regex:/^[A-Za-z0-9._]+$/'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'location_name' => ['nullable', 'string', 'max:100'],
            'is_listed_in_directory' => ['boolean'],
            'sends_shipping_instructions_on_sign' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'store_slug.regex' => 'The public URL may only contain lowercase letters, numbers, and hyphens.',
            'instagram_handle.regex' => 'Enter the handle without the @ sign.',
            'tiktok_handle.regex' => 'Enter the handle without the @ sign.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $slug = $this->input('store_slug');
        $instagram = $this->input('instagram_handle');
        $tiktok = $this->input('tiktok_handle');
        $country = $this->input('country');

        $this->merge([
            'store_slug' => is_string($slug) ? strtolower(trim($slug)) : $slug,
            'instagram_handle' => is_string($instagram) ? ltrim($instagram, '@') : $instagram,
            'tiktok_handle' => is_string($tiktok) ? ltrim($tiktok, '@') : $tiktok,
            'country' => is_string($country) ? strtoupper($country) : $country,
            'is_listed_in_directory' => $this->boolean('is_listed_in_directory'),
            'sends_shipping_instructions_on_sign' => $this->boolean('sends_shipping_instructions_on_sign'),
        ]);
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->boolean('is_listed_in_directory') && ! $this->filled('store_slug')) {
                $validator->errors()->add('store_slug', 'Choose a public URL before listing your shop in the directory.');
            }

            if ($this->boolean('is_listed_in_directory') && ! $this->filled('company_name')) {
                $validator->errors()->add('company_name', 'Add a shop name before listing your shop in the directory.');
            }
        });
    }
}
