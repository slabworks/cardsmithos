<?php

namespace App\Http\Controllers\Concerns;

use App\Catalog\CatalogGames;
use App\Enums\CardCondition;
use App\Enums\CardIssue;
use App\Enums\CardStatus;
use App\Enums\CustomerCardStatus;
use App\Enums\CustomerPhotoKind;
use App\Enums\PaymentMethod;
use App\Enums\RateType;
use App\Enums\ShipmentCarrier;
use App\Enums\ShipmentDirection;
use App\Enums\SubmissionStatus;
use App\Enums\Tcg;
use App\Enums\TreatmentStage;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\CardPhotoMark;
use App\Models\CardTreatment;
use App\Models\Customer;
use App\Models\EstimateItem;
use App\Models\Media;
use App\Models\Payment;
use App\Models\ServiceWaiver;
use App\Models\Shipment;
use App\Models\Submission;
use Illuminate\Support\Collection;

/**
 * Shared Inertia payload shapes for the submission workflow.
 */
trait PresentsShopResources
{
    /**
     * @return array<string, mixed>
     */
    protected function submissionSummary(Submission $submission): array
    {
        return [
            'id' => $submission->id,
            'status' => $submission->status->value,
            'statusLabel' => $submission->status->label(),
            'statusColor' => $submission->status->color(),
            'notes' => $submission->notes,
            'customer' => $submission->relationLoaded('customer') ? [
                'id' => $submission->customer->id,
                'name' => $submission->customer->name,
                'email' => $submission->customer->email,
                'hasSignedWaiver' => $submission->customer->hasSignedWaiver(),
            ] : null,
            'cardsCount' => $submission->cards_count ?? $submission->cards->count(),
            'waiverSigned' => $submission->hasSignedWaiver(),
            'portalUrl' => $submission->portal_token ? $submission->portalUrl() : null,
            'createdAt' => $submission->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function customerSummary(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'platformLabel' => $customer->platform?->label(),
            'handle' => $customer->handle,
            ...$customer->addressAttributes(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function waiverPayload(?ServiceWaiver $waiver): ?array
    {
        if ($waiver === null) {
            return null;
        }

        return [
            'id' => $waiver->id,
            'status' => $waiver->status(),
            'statusLabel' => $waiver->statusLabel(),
            'statusColor' => $waiver->statusColor(),
            'isSigned' => $waiver->isSigned(),
            'isExpired' => $waiver->isExpired(),
            'expiresAt' => $waiver->expires_at->toISOString(),
            'signedAt' => $waiver->signed_at?->toISOString(),
            'signerName' => $waiver->signer_name,
            'signerEmail' => $waiver->signer_email,
            'packageCode' => $waiver->packageCodeLabel(),
            'shippingInstructionsSentAt' => $waiver->shipping_instructions_sent_at?->toISOString(),
            'signingUrl' => $waiver->signingUrl(),
            'customer' => $waiver->relationLoaded('customer') && $waiver->customer
                ? [
                    'id' => $waiver->customer->id,
                    'name' => $waiver->customer->name,
                ]
                : null,
            'createdAt' => $waiver->created_at?->toISOString(),
        ];
    }

    /** @return array{currency: string, hourlyRate: ?string, defaultFixedRate: ?string} */
    protected function submissionCardRates(Submission $submission, ?BusinessSettings $settings): array
    {
        $rates = $submission->cardRateSettings($settings);

        return [
            'currency' => $submission->billingCurrency($settings)->value,
            'hourlyRate' => $rates?->hourly_rate,
            'defaultFixedRate' => $rates?->default_fixed_rate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function cardPayload(Card $card): array
    {
        return [
            'id' => $card->id,
            'catalog_card_id' => $card->catalog_card_id,
            'name' => $card->name,
            'tcg' => $card->tcg->value,
            'tcgLabel' => $card->tcg->label(),
            'collector_number' => $card->collector_number,
            'work_done' => $card->work_done,
            'status' => $card->status->value,
            'statusLabel' => $card->status->label(),
            'statusColor' => $card->status->color(),
            'condition_before' => $card->condition_before?->value,
            'conditionBeforeLabel' => $card->condition_before?->label(),
            'condition_after' => $card->condition_after?->value,
            'conditionAfterLabel' => $card->condition_after?->label(),
            'restoration_time' => $card->restoration_time,
            'rate_type' => $card->rate_type->value,
            'rateTypeLabel' => $card->rate_type->label(),
            'estimated_fee' => $card->estimated_fee,
            'declared_value' => $card->declared_value,
            'fee_is_manual' => $card->fee_is_manual,
            'imageUrl' => $card->catalogCard?->imageUrl(),
            'repairSteps' => $card->repairSteps->map(fn ($step) => ['id' => $step->id, 'description' => $step->description, 'completedAt' => $step->completed_at?->toISOString()])->values(),
            'treatmentWorksheet' => $card->treatment_worksheet,
            'treatments' => $card->treatments->map(fn (CardTreatment $treatment) => [
                'id' => $treatment->id,
                'stage' => $treatment->stage->value,
                'runId' => $treatment->run_id,
                'stageLabel' => $treatment->technique ?? $treatment->stage->label(),
                'notes' => $treatment->notes,
                'startedAt' => $treatment->started_at->toISOString(),
                'endedAt' => $treatment->ended_at?->toISOString(),
                'remindAt' => $treatment->remind_at?->toISOString(),
                'reminderSentAt' => $treatment->reminder_sent_at?->toISOString(),
                'startedBy' => $treatment->creator?->name,
            ])->values(),
            'photos' => $this->cardPhotos($card, Card::PHOTOS_COLLECTION, includeMarks: true),
            'customerUpdate' => $this->customerUpdatePayload($card, includeMarks: true),
        ];
    }

    /**
     * Public portal shape: the card itself plus only customer-visible fields.
     *
     * @return array<string, mixed>
     */
    protected function portalCardPayload(Card $card): array
    {
        return [
            'id' => $card->id,
            'name' => $card->name,
            'tcgLabel' => $card->tcg->label(),
            'collector_number' => $card->collector_number,
            'conditionBeforeLabel' => $card->condition_before?->label(),
            'conditionAfterLabel' => $card->condition_after?->label(),
            'customerUpdate' => $this->customerUpdatePayload($card, includeMarks: true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function customerUpdatePayload(Card $card, bool $includeMarks = false): array
    {
        $update = $card->customerUpdate;
        $status = $update->status;

        return [
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'statusColor' => $status->color(),
            'steps_taken' => $update->steps_taken,
            'steps' => $update->steps(),
            'discussion' => $update->discussion,
            'photos' => $this->cardPhotos($card, Card::CUSTOMER_PHOTOS_COLLECTION, includeKind: true, includeMarks: $includeMarks),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function cardPhotos(Card $card, string $collection, bool $includeKind = false, bool $includeMarks = false): array
    {
        if (! $card->relationLoaded('media')) {
            return [];
        }

        if ($includeMarks) {
            $card->loadMissing('media.marks');
        }

        return array_values($card->getMedia($collection)->map(function (Media $media) use ($includeKind, $includeMarks) {
            $payload = [
                'id' => $media->id,
                'name' => $media->name,
                'url' => $this->cardPhotoUrl($media),
                'thumbUrl' => $this->cardPhotoConversionUrl($media, 'thumb') ?? $this->cardPhotoUrl($media),
                'size' => $media->size,
            ];

            if ($includeKind) {
                $storedKind = $media->getCustomProperty('kind');
                $kind = (is_string($storedKind) ? CustomerPhotoKind::tryFrom($storedKind) : null) ?? CustomerPhotoKind::Pending;

                $payload['kind'] = $kind->value;
                $payload['kindLabel'] = $kind->label();
            }

            if ($includeMarks) {
                $payload['marks'] = $media->marks
                    ->map(fn (CardPhotoMark $mark): array => [
                        'id' => $mark->id,
                        'type' => $mark->type->value,
                        'label' => $mark->label,
                        'geometry' => $mark->geometry,
                        'completed' => $mark->completed_at !== null,
                    ])
                    ->values()
                    ->all();
            }

            return $payload;
        })->all());
    }

    /**
     * @param  Collection<int, Media>  $mediaById
     * @return array<string, mixed>|null
     */
    protected function estimateInquiryDetails(EstimateItem $item, Collection $mediaById): ?array
    {
        $details = $item->inquiry_details;
        if ($details === null) {
            return null;
        }
        $photos = [];
        foreach ($details['photos'] as $reference) {
            $media = $mediaById->get($reference['id']);
            if ($media instanceof Media) {
                $photos[] = ['id' => $media->id, 'url' => $this->cardPhotoUrl($media), 'annotations' => $reference['annotations']];
            }
        }

        return [
            'issueLabels' => array_map(fn (string $issue): string => CardIssue::tryFrom($issue)?->label() ?? $issue, $details['issues']),
            'notes' => $details['notes'],
            'photos' => $photos,
        ];
    }

    protected function cardPhotoUrl(Media $media, string $conversion = ''): string
    {
        return $media->getTemporaryUrl(Media::temporaryUrlExpiresAt(), $conversion);
    }

    protected function cardPhotoConversionUrl(Media $media, string $conversion): ?string
    {
        if (! $media->hasGeneratedConversion($conversion)) {
            return null;
        }

        return $this->cardPhotoUrl($media, $conversion);
    }

    /**
     * @return array<string, mixed>
     */
    protected function paymentPayload(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'amount' => $payment->amount,
            'paid_at' => $payment->paid_at->toDateString(),
            'method' => $payment->method->value,
            'methodLabel' => $payment->method->label(),
            'reference' => $payment->reference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shipmentPayload(Shipment $shipment): array
    {
        return [
            'id' => $shipment->id,
            'direction' => $shipment->direction->value,
            'directionLabel' => $shipment->direction->label(),
            'amount' => $shipment->amount,
            'shipped_at' => $shipment->shipped_at?->toDateString(),
            'hasShipped' => $shipment->shipped_at?->lte(today()) ?? false,
            'carrier' => $shipment->carrier?->value,
            'carrierLabel' => $shipment->carrier?->label(),
            'reference' => $shipment->reference,
            'tracking_number' => $shipment->tracking_number,
            'address_line' => $shipment->address_line,
            'address_city' => $shipment->address_city,
            'address_region' => $shipment->address_region,
            'address_postal_code' => $shipment->address_postal_code,
            'address_country' => $shipment->address_country,
        ];
    }

    /**
     * Enum options the submission workflow forms need.
     *
     * @return array<string, list<array{value: string, label: string}>|list<string>>
     */
    protected function workflowOptions(): array
    {
        return [
            'submissionStatuses' => SubmissionStatus::options(),
            'cardStatuses' => CardStatus::options(),
            'treatmentStages' => array_values(array_filter(TreatmentStage::options(), fn (array $stage) => $stage['value'] !== TreatmentStage::Technique->value)),
            'customerCardStatuses' => CustomerCardStatus::options(),
            'customerPhotoKinds' => CustomerPhotoKind::options(),
            'cardConditions' => CardCondition::options(),
            'tcgs' => Tcg::options(),
            'catalogGames' => CatalogGames::enabled(),
            'rateTypes' => RateType::options(),
            'paymentMethods' => PaymentMethod::options(),
            'shipmentDirections' => ShipmentDirection::options(),
            'shipmentCarriers' => ShipmentCarrier::options(),
        ];
    }
}
