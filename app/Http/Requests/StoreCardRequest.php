<?php

namespace App\Http\Requests;

use App\Enums\CardCondition;
use App\Enums\CardStatus;
use App\Enums\RateType;
use App\Enums\Tcg;
use App\Models\CatalogCard;
use App\Models\Submission;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class StoreCardRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'tcg' => ['required', new Enum(Tcg::class)],
            'collector_number' => ['nullable', 'string', 'max:255'],
            'catalog_card_id' => ['nullable', 'integer', 'exists:catalog_cards,id'],
            'work_done' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', 'required', new Enum(CardStatus::class)],
            'condition_before' => ['nullable', new Enum(CardCondition::class)],
            'condition_after' => ['nullable', new Enum(CardCondition::class)],
            'restoration_time' => ['nullable', 'integer', 'min:0', 'max:8640000'],
            'rate_type' => ['required', new Enum(RateType::class)],
            'estimated_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'declared_value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }

    /**
     * Work cannot start until the customer has signed the waiver.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('status')) {
                return;
            }

            /** @var Submission $submission */
            $submission = $this->route('submission');
            $status = $this->enum('status', CardStatus::class);

            if ($status?->requiresSignedWaiver() && ! $submission->hasSignedWaiver()) {
                $validator->errors()->add('status', 'The customer must sign the service waiver before work can start on this card.');
            }
        });
    }

    /**
     * The catalog card chosen in the form, when the id is present and valid.
     */
    public function catalogCard(): ?CatalogCard
    {
        if (! $this->filled('catalog_card_id')) {
            return null;
        }

        return CatalogCard::query()->find($this->integer('catalog_card_id'));
    }

    /**
     * Whether the shop typed a fee instead of letting the rate compute it.
     */
    public function feeIsManual(): bool
    {
        return $this->filled('estimated_fee');
    }
}
