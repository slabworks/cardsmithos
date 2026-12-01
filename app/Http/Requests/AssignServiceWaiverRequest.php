<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssignServiceWaiverRequest extends FormRequest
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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var ServiceWaiver $waiver */
            $waiver = $this->route('serviceWaiver');

            $contact = $waiver->pendingInquiryEmail();
            if ($contact !== null) {
                if (Inquiry::enabled()) {
                    $validator->errors()->add('customer_id', 'Confirm the customer on the linked repair inquiry.');
                } elseif (! Customer::query()->where('team_id', $waiver->team_id)->whereKey($this->integer('customer_id'))
                    ->matchingEmail($contact)->exists()) {
                    $validator->errors()->add('customer_id', 'Choose the customer with the email address this waiver was issued for.');
                }
            }

            if ($waiver->customer_id !== null) {
                $validator->errors()->add('customer_id', 'This waiver is already assigned to a customer.');
            }
        });
    }
}
