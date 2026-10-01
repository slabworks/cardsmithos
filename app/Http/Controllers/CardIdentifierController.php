<?php

namespace App\Http\Controllers;

use App\Models\Submission;
use App\Models\Team;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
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

        return $pdf->stream("submission-{$submission->id}-card-identifiers.pdf");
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
