<?php

namespace Database\Factories;

use App\Enums\CardPhotoMarkType;
use App\Models\Card;
use App\Models\CardPhotoMark;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\UploadedFile;

/**
 * @extends Factory<CardPhotoMark>
 */
class CardPhotoMarkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_id' => function (): int {
                $card = Card::factory()->create();

                return $card->addMedia(UploadedFile::fake()->image('front.jpg'))
                    ->toMediaCollection(Card::PHOTOS_COLLECTION)
                    ->id;
            },
            'type' => CardPhotoMarkType::Circle,
            'label' => 'Dent 1',
            'geometry' => [
                'x' => 0.2,
                'y' => 0.25,
                'width' => 0.15,
                'height' => 0.12,
            ],
            'completed_at' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => ['completed_at' => now()]);
    }
}
