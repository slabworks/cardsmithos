<?php

namespace App\Catalog;

/**
 * Scrydex games in sync order. Pokémon is first so a limited run fills it
 * before the other games. A null prefix is reserved until Scrydex publishes
 * that game: turning it on is a prefix here, plus a Tcg case for Digimon.
 * Magic stays off because the catalog is too large to import.
 */
final class CatalogGames
{
    /**
     * @var array<string, string|null>
     */
    public const array SOURCES = [
        'pokemon' => 'pokemon',
        'lorcana' => 'lorcana',
        'gundam' => 'gundam',
        'one_piece' => 'onepiece',
        'riftbound' => 'riftbound',
        'magic' => null,
        'yugioh' => null,
        'digimon' => null,
    ];

    /**
     * Games the sync command fetches, Pokémon first.
     *
     * @return list<string>
     */
    public static function enabled(): array
    {
        $games = [];

        foreach (self::SOURCES as $game => $prefix) {
            if (is_string($prefix)) {
                $games[] = $game;
            }
        }

        return $games;
    }

    public static function prefix(string $game): ?string
    {
        $prefix = self::SOURCES[$game] ?? null;

        return is_string($prefix) ? $prefix : null;
    }

    public static function knows(string $game): bool
    {
        return array_key_exists($game, self::SOURCES);
    }
}
