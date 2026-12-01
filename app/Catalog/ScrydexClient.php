<?php

namespace App\Catalog;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ScrydexClient
{
    public const int PAGE_SIZE = 100;

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function expansions(string $prefix): Generator
    {
        $pages = $this->pages(
            $prefix.'/v1/expansions',
            'id,name,code,series,total,language_code,release_date,is_online_only',
        );

        foreach ($pages as $rows) {
            foreach ($rows as $row) {
                yield $row;
            }
        }
    }

    /**
     * @return Generator<int, list<array<string, mixed>>>
     */
    public function cardPages(string $prefix, string $expansionId): Generator
    {
        yield from $this->pages(
            $prefix.'/v1/expansions/'.rawurlencode($expansionId).'/cards',
            'id,name,number,printed_number,rarity,language_code,images',
        );
    }

    public function download(string $url): Response
    {
        return $this->request(timeout: 20)
            ->get($url)
            ->throw();
    }

    /**
     * @return Generator<int, list<array<string, mixed>>>
     */
    private function pages(string $path, string $select): Generator
    {
        $page = 1;
        $fetched = 0;
        $continue = false;

        do {
            $payload = $this->get($path, [
                'page' => $page,
                'page_size' => self::PAGE_SIZE,
                'select' => $select,
            ]);

            $data = $payload['data'] ?? [];

            if (! is_array($data) || $data === []) {
                break;
            }

            yield array_values(array_filter($data, is_array(...)));

            $fetched += count($data);
            $page++;
            $total = $payload['totalCount'] ?? $payload['total_count'] ?? null;

            if ($total === null) {
                $continue = count($data) >= self::PAGE_SIZE;
            } else {
                $continue = $fetched < (int) $total;
            }
        } while ($continue);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query): array
    {
        $payload = $this->request()
            ->withHeaders([
                'X-Api-Key' => (string) config('services.scrydex.key'),
                'X-Team-ID' => (string) config('services.scrydex.team_id'),
            ])
            ->get($path, $query)
            ->throw()
            ->json();

        if (! is_array($payload)) {
            throw new RuntimeException('Scrydex returned an unexpected response.');
        }

        return $payload;
    }

    private function request(int $timeout = 15): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.scrydex.url'), '/'))
            ->connectTimeout(3)
            ->timeout($timeout)
            ->retry([200, 500, 1000], 0, function (Throwable $exception): bool {
                return $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response->serverError() || $exception->response->status() === 429));
            });
    }
}
