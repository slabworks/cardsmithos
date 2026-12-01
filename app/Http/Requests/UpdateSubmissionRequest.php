<?php

namespace App\Http\Requests;

use App\Enums\SubmissionStatus;
use App\Models\Customer;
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
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Submission $submission */
            $submission = $this->route('submission');
            /** @var Team $team */
            $team = $this->route('current_team');

            $status = $this->filled('status')
                ? SubmissionStatus::tryFrom((string) $this->input('status'))
                : $submission->status;

            $customer = $submission->customer;
            $customerIdChanged = false;

            if ($this->filled('customer_id')) {
                $incomingId = (int) $this->input('customer_id');
                $customerIdChanged = $incomingId !== $submission->customer_id;
                if ($customerIdChanged && $submission->estimate_id !== null) {
                    $validator->errors()->add('customer_id', 'This submission belongs to the customer who approved its quote.');

                    return;
                }

                $customer = Customer::query()
                    ->where('team_id', $team->id)
                    ->find($incomingId) ?? $customer;
            }

            if (! $status?->requiresSignedWaiver() || $customer->hasSignedWaiver()) {
                return;
            }

            if ($customerIdChanged) {
                $validator->errors()->add(
                    'customer_id',
                    'The new customer must sign the service waiver before they can take over a submission that is in progress or complete.',
                );

                return;
            }

            $validator->errors()->add('status', 'The customer must sign the service waiver before work can start.');
        });
    }
}
