<?php

namespace App\Catalog;

use App\Models\CatalogSet;

class SetArtwork
{
    /** @param array<string,mixed> $expansion */
    public function fill(CatalogSet $set, array $expansion): void
    {
        foreach (['logo', 'symbol'] as $type) {
            $url = $expansion[$type] ?? null;
            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https') {
                $set->setAttribute($type.'_url', $url);
            }
        }
    }
}
