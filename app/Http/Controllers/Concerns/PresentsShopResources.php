<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\CardCondition;
use App\Enums\CardStatus;
use App\Enums\CustomerCardStatus;
use App\Enums\CustomerPhotoKind;
use App\Enums\PaymentMethod;
use App\Enums\RateType;
use App\Enums\ShipmentCarrier;
use App\Enums\ShipmentDirection;
use App\Enums\SubmissionStatus;
use App\Enums\Tcg;
use App\Models\Card;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\ServiceWaiver;
use App\Models\Shipment;
use App\Models\Submission;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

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

    /**
     * @return array<string, mixed>
     */
    protected function cardPayload(Card $card): array
    {
        return [
            'id' => $card->id,
            'name' => $card->name,
            'tcg' => $card->tcg->value,
            'tcgLabel' => $card->tcg->label(),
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
            'fee_is_manual' => $card->fee_is_manual,
            'photos' => $this->cardPhotos($card, Card::PHOTOS_COLLECTION),
            'customerUpdate' => $this->customerUpdatePayload($card),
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
            'conditionBeforeLabel' => $card->condition_before?->label(),
            'conditionAfterLabel' => $card->condition_after?->label(),
            'customerUpdate' => $this->customerUpdatePayload($card),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function customerUpdatePayload(Card $card): array
    {
        $update = $card->relationLoaded('customerUpdate')
            ? $card->customerUpdate
            : $card->customerUpdate()->first();

        $status = $update?->status ?? CustomerCardStatus::Pending;

        return [
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'statusColor' => $status->color(),
            'steps_taken' => $update?->steps_taken,
            'steps' => $update?->steps() ?? [],
            'discussion' => $update?->discussion,
            'photos' => $this->cardPhotos($card, Card::CUSTOMER_PHOTOS_COLLECTION, includeKind: true),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function cardPhotos(Card $card, string $collection, bool $includeKind = false): array
    {
        if (! $card->relationLoaded('media')) {
            return [];
        }

        return $card->getMedia($collection)->map(function (Media $media) use ($includeKind) {
            $payload = [
                'id' => $media->id,
                'name' => $media->name,
                'url' => $this->cardPhotoUrl($media),
                'size' => $media->size,
            ];

            if ($includeKind) {
                $kind = CustomerPhotoKind::tryFrom((string) $media->getCustomProperty('kind'))
                    ?? CustomerPhotoKind::Pending;

                $payload['kind'] = $kind->value;
                $payload['kindLabel'] = $kind->label();
            }

            return $payload;
        })->values()->all();
    }

    protected function cardPhotoUrl(Media $media): string
    {
        $disk = Storage::disk($media->disk);

        if ($disk instanceof FilesystemAdapter && $disk->providesTemporaryUrls()) {
            return $media->getTemporaryUrl(
                now()->addMinutes((int) config('media-library.temporary_url_default_lifetime')),
            );
        }

        return $media->getUrl();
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
     * @return array<string, list<array{value: string, label: string}>>
     */
    protected function workflowOptions(): array
    {
        return [
            'submissionStatuses' => SubmissionStatus::options(),
            'cardStatuses' => CardStatus::options(),
            'customerCardStatuses' => CustomerCardStatus::options(),
            'customerPhotoKinds' => CustomerPhotoKind::options(),
            'cardConditions' => CardCondition::options(),
            'tcgs' => Tcg::options(),
            'rateTypes' => RateType::options(),
            'paymentMethods' => PaymentMethod::options(),
            'shipmentDirections' => ShipmentDirection::options(),
            'shipmentCarriers' => ShipmentCarrier::options(),
        ];
    }
}
