<?php

namespace App\Http\Requests;

use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSubmissionRequest extends FormRequest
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
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where('team_id', $team->id),
            ],
            'waiver_id' => [
                'nullable', 'integer',
                Rule::exists('service_waivers', 'id')->where('team_id', $team->id)
                    ->where('customer_id', $this->integer('customer_id'))->whereNotNull('signed_at'),
            ],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.exists' => 'Choose one of your shop\'s customers.',
        ];
    }
}
