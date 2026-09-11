<?php

namespace App\Http\Requests;

use App\Enums\SubmissionStatus;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class UpdateSubmissionRequest extends FormRequest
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
                'sometimes',
                'required',
                'integer',
                Rule::exists('customers', 'id')->where('team_id', $team->id),
            ],
            'status' => ['sometimes', 'required', new Enum(SubmissionStatus::class)],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * Work cannot start until the customer has signed the waiver.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Submission $submission */
            $submission = $this->route('submission');
            $status = SubmissionStatus::tryFrom((string) $this->input('status'));

            if ($status?->requiresSignedWaiver() && ! $submission->hasSignedWaiver()) {
                $validator->errors()->add('status', 'The customer must sign the service waiver before work can start.');
            }
        });
    }
}
