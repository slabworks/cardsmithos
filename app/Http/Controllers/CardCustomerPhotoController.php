<?php

namespace App\Http\Controllers;

use App\Enums\CustomerPhotoKind;
use App\Http\Requests\StoreCardCustomerPhotoRequest;
use App\Models\Card;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CardCustomerPhotoController extends Controller
{
    public function store(StoreCardCustomerPhotoRequest $request, Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('update', $card);

        $kind = CustomerPhotoKind::from($request->validated('kind'));

        /** @var list<UploadedFile> $photos */
        $photos = $request->file('photos', []);

        foreach ($photos as $photo) {
            $card->addMedia($photo)
                ->withCustomProperties(['kind' => $kind->value])
                ->toMediaCollection(Card::CUSTOMER_PHOTOS_COLLECTION);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Portal photos uploaded.')]);

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Card $card, Media $media): RedirectResponse
    {
        Gate::authorize('update', $card);

        abort_unless($media->collection_name === Card::CUSTOMER_PHOTOS_COLLECTION, 404);

        $media->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Portal photo removed.')]);

        return back();
    }
}
