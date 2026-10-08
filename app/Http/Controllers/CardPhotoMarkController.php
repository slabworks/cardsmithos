<?php

namespace App\Http\Controllers;

use App\Enums\CardPhotoMarkType;
use App\Http\Requests\StoreCardPhotoMarkRequest;
use App\Http\Requests\UpdateCardPhotoMarkRequest;
use App\Models\Card;
use App\Models\CardPhotoMark;
use App\Models\Media;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CardPhotoMarkController extends Controller
{
    public function store(StoreCardPhotoMarkRequest $request, Team $current_team, Submission $submission, Card $card, Media $media): RedirectResponse
    {
        Gate::authorize('update', $card);
        $this->ensurePhoto($media);

        $media->marks()->create([
            'type' => CardPhotoMarkType::from($request->string('type')->toString()),
            'label' => $request->string('label')->toString(),
            'geometry' => $request->markGeometry(),
        ]);

        return back();
    }

    public function update(UpdateCardPhotoMarkRequest $request, Team $current_team, Submission $submission, Card $card, Media $media, CardPhotoMark $mark): RedirectResponse
    {
        Gate::authorize('update', $card);
        $this->ensurePhoto($media);

        if ($request->exists('label')) {
            $mark->label = $request->string('label')->toString();
        }

        if ($request->exists('geometry')) {
            $mark->geometry = $request->markGeometry();
        }

        if ($request->exists('completed')) {
            $mark->completed_at = $request->boolean('completed') ? now() : null;
        }

        $mark->save();

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Card $card, Media $media, CardPhotoMark $mark): RedirectResponse
    {
        Gate::authorize('update', $card);
        $this->ensurePhoto($media);

        $mark->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Issue removed.')]);

        return back();
    }

    private function ensurePhoto(Media $media): void
    {
        abort_unless(in_array($media->collection_name, [Card::PHOTOS_COLLECTION, Card::CUSTOMER_PHOTOS_COLLECTION], true), 404);
    }
}
