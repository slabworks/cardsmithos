<?php

namespace App\Http\Controllers;

use App\Actions\Submissions\StoreCardPhotos;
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
    public function store(StoreCardCustomerPhotoRequest $request, Team $current_team, Submission $submission, Card $card, StoreCardPhotos $storePhotos): RedirectResponse
    {
        Gate::authorize('update', $card);

        $kind = CustomerPhotoKind::from($request->validated('kind'));

        /** @var array<array-key, UploadedFile> $photos */
        $photos = $request->file('photos', []);

        $storePhotos->handle($card, array_values($photos), $request->validated('upload_ids', []), $kind);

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
