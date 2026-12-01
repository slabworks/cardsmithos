<?php

namespace App\Actions\Inquiries;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CanadaPostBoxPrices
{
    public const string SOURCE_URL = 'https://www.canadapost-postescanada.ca/cpc/en/personal/stamps-and-packaging/flat-rate-box.page';

    public const string CACHE_KEY = 'shipping:canada-post:flat-rate-boxes:v1';

    private const array FALLBACK = [
        'checkedAt' => '2026-11-08',
        'boxes' => [
            ['label' => 'Extra small', 'price' => 18.99, 'dimensions' => '22.5 × 15.5 × 7.62 cm'],
            ['label' => 'Small', 'price' => 21.99, 'dimensions' => '32 × 24 × 8 cm'],
            ['label' => 'Medium', 'price' => 24.99, 'dimensions' => '37.9 × 26 × 12 cm'],
            ['label' => 'Large', 'price' => 32.99, 'dimensions' => '40.3 × 29.8 × 18.7 cm'],
        ],
    ];

    /** @return array{checkedAt: string, boxes: list<array{label: string, price: float, dimensions: string}>} */
    public function current(): array
    {
        $snapshot = Cache::get(self::CACHE_KEY);

        if (! is_array($snapshot) || ! is_string($snapshot['checkedAt'] ?? null) || ! is_array($snapshot['boxes'] ?? null)) {
            return self::FALLBACK;
        }

        $boxes = [];
        foreach ($snapshot['boxes'] as $box) {
            if (! is_array($box) || ! is_string($box['label'] ?? null) || ! is_numeric($box['price'] ?? null)
                || ! is_string($box['dimensions'] ?? null)) {
                return self::FALLBACK;
            }

            $boxes[] = ['label' => $box['label'], 'price' => (float) $box['price'], 'dimensions' => $box['dimensions']];
        }

        return ['checkedAt' => $snapshot['checkedAt'], 'boxes' => $boxes];
    }

    /** @return array{checkedAt: string, boxes: list<array{label: string, price: float, dimensions: string}>} */
    public function refresh(): array
    {
        $html = Http::connectTimeout(3)->timeout(15)->get(self::SOURCE_URL)->throw()->body();
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            if (! $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET)) {
                throw new RuntimeException('Canada Post did not return a readable price page.');
            }
            $xpath = new DOMXPath($document);
            $tables = $xpath->query('//table[caption[normalize-space(.)="Box sizes and costs"]]');
            if ($tables === false || $tables->length !== 1 || ! ($table = $tables->item(0)) instanceof DOMElement) {
                throw new RuntimeException('Canada Post box price table was not found or is ambiguous.');
            }

            $headers = $this->cells($xpath, $table, './thead/tr/*[normalize-space(.)!=""]');
            $prices = $this->cells($xpath, $table, './tbody/tr[th[normalize-space(.)="Price"]]/td');
            $dimensions = $this->cells($xpath, $table, './tbody/tr[th[starts-with(normalize-space(.),"Dimensions:")]]/td');
            $weights = $this->cells($xpath, $table, './tbody/tr[th[normalize-space(.)="Max. weight"]]/td');
            $boxes = [];
            foreach (['Extra small', 'Small', 'Medium', 'Large'] as $index => $label) {
                $heading = trim(preg_replace('/\s*\(\d{4}\)\s*/', '', $headers[$index]) ?? '');
                $price = trim($prices[$index]);
                $size = trim($dimensions[$index]);
                $weight = trim($weights[$index]);
                if ($heading !== $label || ! preg_match('/^\$(\d{1,3}\.\d{2})$/', $price, $amount)
                    || (float) $amount[1] <= 0
                    || ! preg_match('/^(\d+(?:\.\d+)?)\s*cm\s*x\s*(\d+(?:\.\d+)?)\s*cm\s*x\s*(\d+(?:\.\d+)?)\s*cm\b/i', $size, $measurements)
                    || ! preg_match('/^up to 5\s*kg$/i', $weight)) {
                    throw new RuntimeException('Canada Post box details could not be validated. Keeping previous prices.');
                }
                $boxes[] = ['label' => $label, 'price' => (float) $amount[1], 'dimensions' => "{$measurements[1]} × {$measurements[2]} × {$measurements[3]} cm"];
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $snapshot = ['checkedAt' => now()->toDateString(), 'boxes' => $boxes];
        Cache::forever(self::CACHE_KEY, $snapshot);

        return $snapshot;
    }

    /** @return list<string> */
    private function cells(DOMXPath $xpath, DOMElement $table, string $expression): array
    {
        $nodes = $xpath->query($expression, $table);
        if ($nodes === false || $nodes->length !== 4) {
            throw new RuntimeException('Canada Post box table structure changed. Keeping previous prices.');
        }
        $values = [];
        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                throw new RuntimeException('Canada Post box table contains unexpected content.');
            }
            $values[] = trim($node->textContent);
        }

        return $values;
    }
}
