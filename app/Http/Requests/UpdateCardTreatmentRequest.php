<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCardTreatmentRequest extends FormRequest
{
    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['finish', 'reschedule', 'cancel_reminder'])],
            'reminder_minutes' => ['exclude_unless:action,reschedule', 'required', 'integer', 'min:1', 'max:43200'],
        ];
    }
}
