<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendCustomerCommunicationRequest extends FormRequest
{
    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'submission_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(['received', 'progress', 'finished', 'shipped', 'invoice'])],
            'tracking_number' => ['required_if:type,shipped', 'nullable', 'string', 'max:255'],
            'additional_fees' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'shipping_needed' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }
}
