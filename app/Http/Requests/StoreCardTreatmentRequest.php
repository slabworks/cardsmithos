<?php

namespace App\Http\Requests;

use App\Enums\TreatmentStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCardTreatmentRequest extends FormRequest
{
    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'stage' => ['required', Rule::enum(TreatmentStage::class)->except(TreatmentStage::Technique)],
            'notes' => ['nullable', 'string', 'max:10000'],
            'reminder_minutes' => ['nullable', 'integer', 'min:1', 'max:43200'],
        ];
    }
}
