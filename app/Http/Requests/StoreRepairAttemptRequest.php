<?php

namespace App\Http\Requests;

use App\Enums\CardIssue;
use Illuminate\Foundation\Http\FormRequest;

class StoreRepairAttemptRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'source_card_id' => 'sometimes|required|integer',
            'worksheet_version' => 'required_with:source_card_id|integer|min:0',
            'share_measurements' => 'sometimes|boolean',
            'title' => 'required|string|max:180',
            'body' => 'required|string|max:30000',
            'damage_tags' => 'sometimes|array|list|max:'.count(CardIssue::cases()),
            'damage_tags.*' => 'required|string|distinct|in:'.implode(',', CardIssue::values()),
            'observed_damage' => 'nullable|string|max:3000',
            'materials' => 'nullable|string|max:3000',
            'status' => 'nullable|in:success,failure',
            'outcome' => 'nullable|string|max:3000',
            'attachments' => 'sometimes|array|max:6',
            'attachments.*' => 'required|file|mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm|max:10240',
        ];
    }
}
