<?php

namespace App\Http\Controllers;

use App\Models\ServiceWaiver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class PackageCodeController extends Controller
{
    /**
     * Open the waiver that belongs to a package slip.
     */
    public function __invoke(string $code): RedirectResponse
    {
        $waiver = $this->waiverForCode($code);

        abort_unless(request()->user()?->belongsToTeam($waiver->team) === true, 404);

        return to_route('waivers.show', [
            'current_team' => $waiver->team,
            'serviceWaiver' => $waiver,
        ]);
    }

    /**
     * PNG of the package slip QR code, for the shipping email.
     */
    public function qr(string $code): Response
    {
        $waiver = $this->waiverForCode($code);

        return response($waiver->packageQrPng(), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }

    private function waiverForCode(string $code): ServiceWaiver
    {
        return ServiceWaiver::query()
            ->has('team')
            ->where('package_code', ServiceWaiver::normalizePackageCode($code))
            ->firstOrFail();
    }
}
