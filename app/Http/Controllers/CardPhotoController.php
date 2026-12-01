<?php

namespace App\Http\Controllers;

use App\Actions\Submissions\StoreCardPhotos;
use App\Http\Requests\StoreCardPhotoRequest;
use App\Models\Card;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CardPhotoController extends Controller
{
    public function index(Team $current_team, Submission $submission, Card $card): RedirectResponse
    {
        Gate::authorize('view', $card);

        return redirect()->to(route('submissions.cards.edit', [$current_team, $submission, $card]).'#photos');
    }

    public function store(StoreCardPhotoRequest $request, Team $current_team, Submission $submission, Card $card, StoreCardPhotos $storePhotos): RedirectResponse
    {
        Gate::authorize('update', $card);

        /** @var array<array-key, UploadedFile> $photos */
        $photos = $request->file('photos', []);

        $storePhotos->handle($card, array_values($photos), $request->validated('upload_ids', []));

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
