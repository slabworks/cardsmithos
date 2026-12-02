<?php

namespace App\Http\Controllers;

use App\Models\Card;
use App\Models\Submission;
use App\Models\Team;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printable stickers for the cards on a submission. Nothing is persisted.
 */
class CardIdentifierController extends Controller
{
    public function __invoke(Team $current_team, Submission $submission): Response
    {
        Gate::authorize('view', $submission);

        $submission->load([
            'customer',
            'cards' => fn ($query) => $query->orderBy('id'),
        ]);

        $submissionUrl = route('submissions.show', [
            'current_team' => $current_team,
            'submission' => $submission,
        ]);

        $pdf = Pdf::loadView('submissions.identifiers', [
            'submission' => $submission,
            'customerName' => $submission->customer->name,
            'cards' => $submission->cards,
            'submissionUrl' => $submissionUrl,
            'qrDataUri' => $this->qrDataUri($submissionUrl),
        ])->setPaper('letter');

        return $pdf->stream("submission-{$submission->team_number}-card-identifiers.pdf");
    }

    public function selected(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', Submission::class);

        $request->validate([
            'card_ids' => ['required', 'array', 'min:1'],
            'card_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $cardIds = $request->array('card_ids');

        $cards = Card::query()
            ->whereIn('submission_id', $current_team->submissions()->select('id'))
            ->whereIn('team_number', $cardIds)
            ->with('submission.customer')
            ->orderBy('submission_id')
            ->orderBy('id')
            ->get();

        abort_unless($cards->count() === count($cardIds), 404);

        $submissions = $cards->map(fn (Card $card): Submission => $card->submission)->unique('id');
        $identifiers = $submissions->mapWithKeys(function (Submission $submission) use ($current_team): array {
            $url = route('submissions.show', [$current_team, $submission]);

            return [$submission->id => [
                'customerName' => $submission->customer->name,
                'submissionUrl' => $url,
                'qrDataUri' => $this->qrDataUri($url),
            ]];
        });

        return Pdf::loadView('submissions.identifiers', [
            'submission' => null,
            'cards' => $cards,
            'identifiers' => $identifiers,
        ])->setPaper('letter')->stream('selected-card-identifiers.pdf');
    }

    /**
     * PNG data URI of a QR code. Medium error correction survives a scuffed sticker.
     */
    private function qrDataUri(string $url): string
    {
        $png = (new Writer(new GDLibRenderer(240, margin: 2)))->writeString(
            $url,
            ecLevel: ErrorCorrectionLevel::M(),
        );

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
