<?php

namespace App\Http\Controllers;

use App\Models\BusinessSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DirectoryController extends Controller
{
    /**
     * Public list of shops, filterable by location. Never shows rates.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $country = strtoupper(trim((string) $request->query('country', '')));

        $shops = BusinessSettings::query()
            ->listed()
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('company_name', 'like', "%{$search}%")
                ->orWhere('location_name', 'like', "%{$search}%")))
            ->when(strlen($country) === 2, fn ($query) => $query->where('country', $country))
            ->with(['media', 'team'])
            ->orderBy('company_name')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (BusinessSettings $shop) => $this->publicProfile($shop));

        $countries = BusinessSettings::query()
            ->listed()
            ->whereNotNull('country')
            ->distinct()
            ->orderBy('country')
            ->pluck('country');

        return Inertia::render('directory/index', [
            'shops' => $shops,
            'countries' => $countries,
            'filters' => [
                'search' => $search,
                'country' => $country,
            ],
        ]);
    }

    /**
     * Public shop profile.
     */
    public function show(string $slug): Response
    {
        $shop = BusinessSettings::query()->listed()->where('store_slug', $slug)->firstOrFail();

        return Inertia::render('directory/show', [
            'shop' => $this->publicProfile($shop),
        ]);
    }

    /**
     * Only the fields that are safe to expose publicly.
     *
     * @return array<string, mixed>
     */
    private function publicProfile(BusinessSettings $shop): array
    {
        return [
            'slug' => $shop->store_slug,
            'name' => $shop->company_name ?? $shop->team->name,
            'logoUrl' => $shop->logoUrl(),
            'bio' => $shop->bio,
            'country' => $shop->country,
            'locationName' => $shop->location_name,
            'contactEmail' => $shop->contact_email,
            'contactPhone' => $shop->contact_phone,
            'instagramHandle' => $shop->instagram_handle,
            'tiktokHandle' => $shop->tiktok_handle,
        ];
    }
}
