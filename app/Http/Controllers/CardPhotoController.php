<?php

namespace App\Http\Controllers;

use App\Enums\CustomerPhotoKind;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Http\Requests\StoreCardPhotoRequest;
use App\Models\Card;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CardPhotoController extends Controller
{
    use PresentsShopResources;

    public function index(Team $current_team, Submission $submission, Card $card): Response
    {
        Gate::authorize('view', $card);

        $card->load(['media.marks', 'customerUpdate', 'submission.customer.currentWaiver']);

        return Inertia::render('submissions/cards/photos', [
            'submission' => $this->submissionSummary($card->submission),
            'card' => $this->cardPayload($card),
            'customerPhotoKinds' => CustomerPhotoKind::options(),
        ]);
    }

    public function store(StoreCardPhotoRequest $request, Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('update', $card);

        /** @var list<UploadedFile> $photos */
        $photos = $request->file('photos', []);

        foreach ($photos as $photo) {
            $card->addMedia($photo)->toMediaCollection(Card::PHOTOS_COLLECTION);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photos uploaded.')]);

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Card $card, Media $media): RedirectResponse
    {
        Gate::authorize('update', $card);

        abort_unless($media->collection_name === Card::PHOTOS_COLLECTION, 404);

        $media->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photo removed.')]);

        return back();
    }
}
