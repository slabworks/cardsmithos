<?php

namespace App\Http\Controllers;

use App\Models\BusinessSettings;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * Public URLs Google should crawl: the marketing site, the directory, and listed shops.
     */
    public function __invoke(): Response
    {
        $urls = [
            ['loc' => route('home'), 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['loc' => route('directory.index'), 'changefreq' => 'weekly', 'priority' => '0.8'],
        ];

        $shops = BusinessSettings::query()
            ->listed()
            ->whereNotNull('company_name')
            ->where('company_name', '!=', '')
            ->orderBy('store_slug')
            ->get(['store_slug', 'updated_at']);

        foreach ($shops as $shop) {
            if (blank($shop->store_slug)) {
                continue;
            }

            $urls[] = [
                'loc' => route('directory.show', ['slug' => $shop->store_slug]),
                'lastmod' => $shop->updated_at?->toDateString(),
                'changefreq' => 'weekly',
                'priority' => '0.6',
            ];
        }

        $entries = collect($urls)
            ->map(fn (array $entry): string => $this->urlElement($entry))
            ->implode('');

        return response(
            '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$entries.'</urlset>',
            200,
            ['Content-Type' => 'application/xml; charset=UTF-8'],
        );
    }

    /**
     * @param  array{loc: string, changefreq: string, priority: string, lastmod?: string|null}  $entry
     */
    private function urlElement(array $entry): string
    {
        $xml = '<url><loc>'.e($entry['loc']).'</loc>';

        if (filled($entry['lastmod'] ?? null)) {
            $xml .= '<lastmod>'.e($entry['lastmod']).'</lastmod>';
        }

        return $xml.'<changefreq>'.e($entry['changefreq']).'</changefreq><priority>'.e($entry['priority']).'</priority></url>';
    }
}
