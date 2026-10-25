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
            'service_waiver_id' => ['required', 'integer', Rule::exists('service_waivers', 'id')->where('team_id', $team->id)],
            'import_cards' => ['boolean'],
        ];
    }
}
