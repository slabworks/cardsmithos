<?php

namespace App\Actions\Inquiries;

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Models\Inquiry;
use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateEstimateFromInquiry
{
    public function handle(Inquiry $inquiry, User $user): Estimate
    {
        return DB::transaction(function () use ($inquiry, $user): Estimate {
            $inquiry = Inquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            $draft = $inquiry->estimates()->where('team_id', $inquiry->team_id)->where('status', EstimateStatus::Draft)->latest('id')->first();
            if ($draft !== null) {
                return $draft;
            }
            if ($inquiry->cards === []) {
                throw ValidationException::withMessages(['estimate' => 'This inquiry has no cards to quote.']);
            }
            $settings = $inquiry->team->settings();
            $estimate = $inquiry->team->estimates()->create([
                'inquiry_id' => $inquiry->id,
                'service_waiver_id' => $inquiry->confirmed_at === null ? null : $inquiry->waiver()->where('team_id', $inquiry->team_id)->value('id'),
                'user_id' => $user->id,
                'status' => EstimateStatus::Draft,
                'currency' => $settings->currency,
                'tax_basis_points' => Estimate::cents((string) ($settings->tax_rate ?? '0')),
                'customer_name' => $inquiry->name,
                'customer_email' => $inquiry->email,
                'terms' => Estimate::TERMS,
            ]);
            $photos = $inquiry->getMedia(Inquiry::PHOTOS_COLLECTION);
            foreach ($inquiry->cards as $index => $card) {
                $estimate->items()->create([
                    'position' => $index + 1,
                    'catalog_card_id' => $card['catalog_card_id'] ?? null,
                    'name' => $card['name'],
                    'tcg' => $card['tcg'],
                    'collector_number' => $card['collector_number'] ?? null,
                    'set_name' => $card['set_name'] ?? null,
                    'fee_cents' => 0,
                    'inquiry_details' => [
                        'issues' => $card['issues'] ?? [],
                        'notes' => $card['notes'] ?? null,
                        'photos' => $photos->filter(fn (Media $photo): bool => $photo->inquiryCardIndex() === $index)
                            ->map(fn (Media $photo): array => ['id' => $photo->id, 'annotations' => $photo->getCustomProperty('annotations', [])])->values()->all(),
                    ],
                ]);
            }

            return $estimate;
        });
    }
}
