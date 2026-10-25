<?php

namespace App\Http\Requests;

use App\Enums\EstimateDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondToEstimateRequest extends FormRequest
{
    /**
     * @return list<array{id: int, decision: string}>
     */
    public function decisions(): array
    {
        $decisions = $this->validated('decisions');

        if (! is_array($decisions)) {
            return [];
        }

        $rows = [];

        foreach ($decisions as $decision) {
            if (! is_array($decision)) {
                continue;
            }

            $rows[] = [
                'id' => (int) $decision['id'],
                'decision' => is_string($decision['decision']) ? $decision['decision'] : '',
            ];
        }

        return $rows;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'signer_name' => ['required', 'string', 'max:255'],
            'accepted' => ['required', 'accepted'],
            'customer_note' => ['nullable', 'string', 'max:5000'],
            'decisions' => ['required', 'array', 'min:1', 'max:100'],
            'decisions.*.id' => ['required', 'integer', 'distinct'],
            'decisions.*.decision' => ['required', Rule::enum(EstimateDecision::class)],
        ];
    }
}
