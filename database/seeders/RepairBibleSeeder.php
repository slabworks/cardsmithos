<?php

namespace Database\Seeders;

use App\Enums\Tcg;
use App\Models\CatalogCard;
use App\Models\CatalogSet;
use App\Models\RepairAttempt;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RepairBibleSeeder extends Seeder
{
    public function run(): void
    {
        $releases = [
            'Base Set' => ['Charizard' => 4, 'Blastoise' => 2, 'Venusaur' => 15, 'Pikachu' => 58],
            'Jungle' => ['Flareon' => 3, 'Jolteon' => 4, 'Snorlax' => 11, 'Vaporeon' => 12],
            'Fossil' => ['Articuno' => 2, 'Dragonite' => 4, 'Gengar' => 5, 'Lapras' => 10],
            'Team Rocket' => ['Dark Blastoise' => 3, 'Dark Charizard' => 4, 'Dark Dragonite' => 5, 'Dark Raichu' => 83],
            'Neo Genesis' => ['Lugia' => 9, 'Pichu' => 12, 'Steelix' => 15, 'Typhlosion' => 17],
            'Scarlet & Violet—151' => ['Bulbasaur' => 1, 'Charmander' => 4, 'Squirtle' => 7, 'Mew ex' => 151],
        ];
        $cases = [
            ['Binder curl', 'The long edge lifted off a flat surface.', 'Flat plates and a clean sleeve', 'Compared the side profile before and after a flat hold.', 'The edge stayed level at the next inspection.', 'success'],
            ['Corner fold', 'A diagonal white line crossed the lower corner.', 'Loupe and smooth backing', 'Supported the corner and checked the fold under angled light.', 'The bend relaxed but the broken fibres remained visible.', 'failure'],
            ['Loose surface debris', 'Small raised specks interrupted the front surface.', 'Soft brush and side lighting', 'Lifted loose debris and inspected the surface from two angles.', 'The specks cleared without visible marks.', 'success'],
            ['Pressure dent', 'A shallow circular impression showed under raking light.', 'Flat support and inspection lamp', 'Compared the shadow before and after a supported rest.', 'The impression was still visible at the same angle.', 'failure'],
            ['Edge lift', 'The top edge had separated slightly at one end.', 'Sleeve and flat support', 'Documented the separation and checked the edge after resting the card.', 'Follow-up inspection is pending.', null],
        ];

        DB::transaction(function () use ($releases, $cases): void {
            $author = User::firstOrCreate(['email' => 'repair-examples@example.test'], ['name' => 'Repair Bible demo', 'password' => Str::password()]);
            foreach ($releases as $name => $printings) {
                $set = CatalogSet::firstOrCreate(['game' => Tcg::Pokemon, 'language_code' => 'EN', 'name' => $name], ['external_id' => 'demo-'.Str::slug($name)]);
                if (str_starts_with($set->external_id, 'demo-')) {
                    $artId = match ($name) {
                        'Base Set' => 'base1', 'Jungle' => 'base2', 'Fossil' => 'base3', 'Team Rocket' => 'base5',
                        'Neo Genesis' => 'neo1', 'Scarlet & Violet—151' => 'sv3pt5',
                    };
                    $set->update(['logo_url' => "/set-artwork/{$artId}-logo.png", 'symbol_url' => "/set-artwork/{$artId}-symbol.png"]);
                }
                $subjects = ['Set-wide' => null];
                foreach ($printings as $cardName => $number) {
                    $card = CatalogCard::firstOrCreate(['catalog_set_id' => $set->id, 'name' => $cardName, 'number' => (string) $number], [
                        'external_id' => 'demo-'.Str::slug($name).'-'.$number, 'game' => Tcg::Pokemon, 'language_code' => 'EN',
                    ]);
                    $subjects[$cardName] = $card->id;
                }
                foreach ($subjects as $subject => $cardId) {
                    foreach ($cases as [$title,$damage,$materials,$method,$outcome,$status]) {
                        $attempt = RepairAttempt::firstOrCreate([
                            'user_id' => $author->id, 'catalog_set_id' => $set->id, 'title' => $subject.' · '.$title,
                        ], [
                            'catalog_card_id' => $cardId, 'observed_damage' => $damage, 'materials' => $materials,
                            'body' => "**Sample repair log**\n\n".$method, 'outcome' => $outcome, 'status' => $status,
                        ]);
                        if ($attempt->damage_tags === null) {
                            $attempt->update(['damage_tags' => match ($title) {
                                'Binder curl' => ['warping'],
                                'Corner fold' => ['corner_damage', 'creases'],
                                'Loose surface debris' => ['dirt'],
                                'Pressure dent' => ['dents'],
                                'Edge lift' => ['edge_lifts'],
                            }]);
                        }
                    }
                }
            }
        });
    }
}
