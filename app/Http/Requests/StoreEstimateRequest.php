<?php

namespace App\Http\Requests;

use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEstimateRequest extends FormRequest
{
    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $team = $this->route('current_team');

        if (! $team instanceof Team) {
            abort(404);
        }

        return [
            'service_waiver_id' => ['nullable', 'integer', Rule::exists('service_waivers', 'id')->where('team_id', $team->id)],
            'customer_name' => [Rule::excludeIf($this->filled('service_waiver_id')), 'required', 'string', 'max:255'],
            'customer_email' => [Rule::excludeIf($this->filled('service_waiver_id')), 'nullable', 'email', 'max:255'],
            'import_cards' => ['boolean'],
        ];
    }
}
