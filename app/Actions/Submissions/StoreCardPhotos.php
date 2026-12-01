<?php

namespace App\Actions\Submissions;

use App\Enums\CustomerPhotoKind;
use App\Models\Card;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Uid\Uuid;

class StoreCardPhotos
{
    /**
     * @param  list<UploadedFile>  $photos
     * @param  list<string>  $uploadIds
     */
    public function handle(Card $card, array $photos, array $uploadIds, ?CustomerPhotoKind $kind = null): void
    {
        $collection = $kind === null ? Card::PHOTOS_COLLECTION : Card::CUSTOMER_PHOTOS_COLLECTION;
        $namespace = Uuid::fromString(Uuid::NAMESPACE_URL);

        $uuids = array_map(
            fn (string $id): string => Uuid::v5($namespace, "cards/{$card->id}/{$collection}/{$id}")->toRfc4122(),
            $uploadIds,
        );
        $stored = $uuids === [] ? [] : $card->media()
            ->where('collection_name', $collection)->whereIn('uuid', $uuids)
            ->useWritePdo()->pluck('uuid')->all();

        foreach ($photos as $index => $photo) {
            $uuid = $uuids[$index] ?? null;
            if ($uuid !== null && in_array($uuid, $stored, true)) {
                continue;
            }

            $upload = $card->addMedia($photo)->withCustomProperties($kind === null ? [] : ['kind' => $kind->value]);
            if ($uuid === null) {
                $upload->toMediaCollection($collection);

                continue;
            }

            try {
                DB::transaction(fn () => $upload->withProperties(['uuid' => $uuid])->toMediaCollection($collection));
            } catch (UniqueConstraintViolationException $exception) {
                if (! $card->media()->where('collection_name', $collection)->where('uuid', $uuid)->useWritePdo()->exists()) {
                    throw $exception;
                }
            }
        }
    }
}
