<?php

namespace App\Support;

use App\Models\BusinessSettings;
use App\Models\CatalogSet;
use App\Models\RepairAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Document metadata for the initial HTML response.
 *
 * Crawlers that do not run JavaScript read these values from the root layout.
 */
final class PageMeta
{
    private const string REQUEST_ATTRIBUTE = 'page_meta';

    private function __construct(
        public string $title,
        public string $siteName,
        public string $description,
        public string $canonical,
        public string $robots,
        public string $ogType,
        public string $image,
        public string $imageType,
        public int $imageWidth,
        public int $imageHeight,
        public string $imageAlt,
        public ?string $keywords,
        public ?string $jsonLd,
    ) {}

    public static function for(Request $request): self
    {
        $cached = $request->attributes->get(self::REQUEST_ATTRIBUTE);

        if ($cached instanceof self) {
            return $cached;
        }

        $meta = self::resolve($request);
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $meta);

        return $meta;
    }

    /**
     * @return array{
     *     title: string,
     *     siteName: string,
     *     description: string,
     *     canonical: string,
     *     robots: string,
     *     ogType: string,
     *     image: string,
     *     imageType: string,
     *     imageWidth: int,
     *     imageHeight: int,
     *     imageAlt: string,
     *     keywords: string|null,
     *     jsonLd: string|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'siteName' => $this->siteName,
            'description' => $this->description,
            'canonical' => $this->canonical,
            'robots' => $this->robots,
            'ogType' => $this->ogType,
            'image' => $this->image,
            'imageType' => $this->imageType,
            'imageWidth' => $this->imageWidth,
            'imageHeight' => $this->imageHeight,
            'imageAlt' => $this->imageAlt,
            'keywords' => $this->keywords,
            'jsonLd' => $this->jsonLd,
        ];
    }

    private static function resolve(Request $request): self
    {
        return match ($request->route()?->getName()) {
            'home' => self::home(),
            'repair-bible.index' => self::publicPreview($request, 'Repairs', 'Compare card repair attempts by set, damage type, and result.', 'Repair library', route('repair-bible.index')),
            'repair-bible.set' => self::repairSet($request),
            'repair-bible.show' => self::repairAttempt($request),
            'inquiry.create','inquiry.received' => self::inquiry($request),
            'login','register','password.request' => self::accountPage($request),
            'directory.index' => self::directoryIndex($request),
            'directory.show' => self::directoryShow($request),
            default => self::privatePage(),
        };
    }

    private static function repairSet(Request $request): self
    {
        $set = $request->route('set');
        if (! $set instanceof CatalogSet) {
            return self::privatePage();
        }

        return self::publicPreview($request, $set->name, 'Repair attempts for '.$set->name.' · '.$set->game->label().' · '.$set->language_code, 'Set repairs', route('repair-bible.set', $set));
    }

    private static function repairAttempt(Request $request): self
    {
        $attempt = $request->route('attempt');
        if (! $attempt instanceof RepairAttempt) {
            return self::privatePage();
        }
        $detail = implode(' · ', array_filter([$attempt->set->name, $attempt->card?->name, $attempt->status ? ucfirst($attempt->status) : null]));

        return self::publicPreview($request, $attempt->title, $detail, 'Repair attempt', route('repair-bible.show', $attempt), 'article');
    }

    private static function inquiry(Request $request): self
    {
        $shop = BusinessSettings::query()->listed()->where('store_slug', $request->route('slug'))->first();
        if ($shop === null) {
            return self::privatePage();
        }
        $title = $request->routeIs('inquiry.create') ? 'Repair inquiry' : 'Inquiry received';

        return self::publicPreview($request, $title, $shop->company_name ?? $shop->team->name, 'Shop inquiries', url()->current(), indexable: false);
    }

    private static function accountPage(Request $request): self
    {
        $title = match ($request->route()?->getName()) {
            'login' => 'Log in','register' => 'Create an account',default => 'Reset your password',
        };

        return self::publicPreview($request, $title, config()->string('app.name'), 'Account', url()->current(), indexable: false);
    }

    private static function publicPreview(Request $request, string $title, string $description, string $section, string $url, string $type = 'website', bool $indexable = true): self
    {
        $robots = $indexable ? ($request->query() ? 'noindex, follow' : 'index, follow') : 'noindex, nofollow';

        return self::make(self::documentTitle($title), $description, $url, $robots, $type, null, null, previewSection: $section);
    }

    private static function home(): self
    {
        $description = config()->string('cardsmithos.description');
        $url = route('home');
        $organizationId = $url.'#organization';

        return self::make(
            title: self::documentTitle(config()->string('cardsmithos.title')),
            description: $description,
            canonical: $url,
            robots: 'index, follow',
            ogType: 'website',
            keywords: config()->string('cardsmithos.keywords'),
            structuredData: [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Organization',
                        '@id' => $organizationId,
                        'name' => config('app.name'),
                        'url' => $url,
                        'logo' => url('/apple-touch-icon.png'),
                    ],
                    [
                        '@type' => 'WebSite',
                        '@id' => $url.'#website',
                        'name' => config('app.name'),
                        'url' => $url,
                        'description' => $description,
                        'publisher' => ['@id' => $organizationId],
                        'potentialAction' => [
                            '@type' => 'SearchAction',
                            'target' => [
                                '@type' => 'EntryPoint',
                                'urlTemplate' => route('directory.index').'?search={search_term_string}',
                            ],
                            'query-input' => 'required name=search_term_string',
                        ],
                    ],
                    [
                        '@type' => 'SoftwareApplication',
                        'name' => config('app.name'),
                        'applicationCategory' => 'BusinessApplication',
                        'operatingSystem' => 'Web',
                        'url' => $url,
                        'description' => $description,
                        'offers' => [
                            '@type' => 'Offer',
                            'price' => '0.00',
                            'priceCurrency' => 'USD',
                        ],
                    ],
                ],
            ],
        );
    }

    private static function directoryIndex(Request $request): self
    {
        $description = 'Find independent trading card repair and restoration shops. Reach out directly to ask about services and pricing.';
        $canonical = route('directory.index');
        $filtered = $request->string('search')->trim()->isNotEmpty()
            || $request->string('country')->trim()->isNotEmpty()
            || $request->integer('page') > 1;

        return self::make(
            title: self::documentTitle('Find a card repair shop'),
            description: $description,
            canonical: $canonical,
            robots: $filtered ? 'noindex, follow' : 'index, follow',
            ogType: 'website',
            keywords: 'trading card repair shop, card restoration, find a card repairer',
            previewSection: 'Repair directory',
            structuredData: $filtered ? null : [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => 'Find a card repair shop',
                'description' => $description,
                'url' => $canonical,
                'isPartOf' => [
                    '@type' => 'WebSite',
                    'name' => config('app.name'),
                    'url' => route('home'),
                ],
            ],
        );
    }

    private static function directoryShow(Request $request): self
    {
        $slug = (string) $request->route('slug');
        $shop = BusinessSettings::query()->listed()->where('store_slug', $slug)->first();

        if ($shop === null || blank($shop->company_name) || blank($shop->store_slug)) {
            return self::privatePage();
        }

        $location = collect([$shop->location_name, $shop->country])->filter(filled(...))->implode(', ');
        $fallback = $location !== ''
            ? "{$shop->company_name} is a trading card repair and restoration shop in {$location}."
            : "{$shop->company_name} is a trading card repair and restoration shop.";
        $description = self::summarize($shop->bio, $fallback);
        $url = route('directory.show', ['slug' => $shop->store_slug]);

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'ProfessionalService',
            'name' => $shop->company_name,
            'description' => $description,
            'url' => $url,
        ];

        if (($logoUrl = $shop->logoUrl()) !== null) {
            $data['logo'] = $logoUrl;
        }

        $address = array_filter([
            '@type' => 'PostalAddress',
            'addressLocality' => filled($shop->location_name) ? $shop->location_name : null,
            'addressCountry' => filled($shop->country) ? $shop->country : null,
        ]);

        if (count($address) > 1) {
            $data['address'] = $address;
        }

        if (filled($shop->contact_email) && filter_var($shop->contact_email, FILTER_VALIDATE_EMAIL)) {
            $data['email'] = $shop->contact_email;
        }

        if (filled($shop->contact_phone)) {
            $data['telephone'] = trim($shop->contact_phone);
        }

        $sameAs = array_values(array_filter([
            self::socialUrl('https://instagram.com/', $shop->instagram_handle),
            self::socialUrl('https://www.tiktok.com/@', $shop->tiktok_handle),
        ]));

        if ($sameAs !== []) {
            $data['sameAs'] = $sameAs;
        }

        return self::make(
            title: self::documentTitle($shop->company_name),
            description: $description,
            canonical: $url,
            robots: 'index, follow',
            ogType: 'profile',
            keywords: null,
            structuredData: $data,
            previewSection: 'Shop profile',
        );
    }

    private static function privatePage(): self
    {
        return self::make(
            title: self::documentTitle(),
            description: config()->string('cardsmithos.description'),
            canonical: url()->current(),
            robots: 'noindex, nofollow',
            ogType: 'website',
            keywords: null,
            structuredData: null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $structuredData
     */
    private static function make(
        string $title,
        string $description,
        string $canonical,
        string $robots,
        string $ogType,
        ?string $keywords,
        ?array $structuredData,
        ?string $previewSection = null,
    ): self {
        $jsonLd = null;

        if ($structuredData !== null) {
            $jsonLd = json_encode(
                $structuredData,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
            );
        }

        $previewTitle = Str::beforeLast($title, ' - '.config()->string('app.name'));
        $preview = $previewSection === null ? null : URL::signedRoute('social-preview', [
            'section' => $previewSection, 'title' => Str::limit($previewTitle, 200), 'detail' => Str::limit($description, 160),
            'page' => parse_url($canonical, PHP_URL_PATH),
        ], absolute: false);

        return new self(
            title: $title,
            siteName: config()->string('app.name', 'CardsmithOS'),
            description: $description,
            canonical: $canonical,
            robots: $robots,
            ogType: $ogType,
            image: url($preview ?? '/og.webp'),
            imageType: $preview ? 'image/png' : 'image/webp',
            imageWidth: 1200,
            imageHeight: 630,
            imageAlt: $preview ? $previewSection.' · '.$previewTitle : 'CardsmithOS, the operating system for trading card repair shops',
            keywords: $keywords,
            jsonLd: $jsonLd,
        );
    }

    private static function documentTitle(?string $pageTitle = null): string
    {
        $appName = config()->string('app.name', 'CardsmithOS');

        if (blank($pageTitle)) {
            return $appName;
        }

        return "{$pageTitle} - {$appName}";
    }

    private static function summarize(?string $text, string $fallback): string
    {
        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $text)));

        if ($plain === '') {
            return $fallback;
        }

        // The ellipsis is appended after this width, which keeps the snippet within 160 characters.
        return Str::limit($plain, 157);
    }

    private static function socialUrl(string $base, ?string $handle): ?string
    {
        $handle = ltrim(trim((string) $handle), '@');

        if ($handle === '' || preg_match('/^[A-Za-z0-9._]+$/', $handle) !== 1) {
            return null;
        }

        return $base.$handle;
    }
}
