<?php

namespace App\Console\Commands;

use App\Enums\SubmissionStatus;
use App\Enums\Tcg;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

#[Signature('app:setup {--catalog : Import up to 25 cards from Scrydex} {--shipping-prices : Refresh Canada Post flat-rate box prices}')]
#[Description('Populate a local demo shop with sample repairs and before-and-after photos')]
class SetupDemo extends Command
{
    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Demo setup is available only in local and testing environments.');

            return self::FAILURE;
        }

        $result = Cache::lock('app:setup:demo', 300)->get(fn (): int => $this->seedShop());
        if ($result === false) {
            $this->error('Another demo setup is running. Try again when it finishes.');

            return self::FAILURE;
        }

        if ($result !== self::SUCCESS) {
            return self::FAILURE;
        }

        $this->info('Demo ready. Sign in as test@example.com with password password. Open the Moon Atlas practice card to see its photos.');

        if ($this->option('catalog') && $this->call('catalog:sync', ['--limit' => 25]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        return $this->option('shipping-prices') ? $this->call('shipping:refresh-prices') : self::SUCCESS;
    }

    private function seedShop(): int
    {
        if (! User::query()->where('email', 'test@example.com')->exists()) {
            DB::transaction(fn (): int => $this->call('db:seed', ['--no-interaction' => true]));
        }

        $settings = BusinessSettings::query()->where('store_slug', 'press-and-restore')
            ->whereHas('team.members', fn ($query) => $query->where('email', 'test@example.com'))
            ->first();
        if (! $settings) {
            $this->error('Demo shop missing. Use a fresh local database for the demo.');

            return self::FAILURE;
        }

        $card = Card::query()->whereHas('submission', fn ($query) => $query->where('team_id', $settings->team_id))
            ->where('name', 'Moon Atlas practice card')->first();
        if (! $card) {
            $submission = $settings->team->submissions()->where('status', SubmissionStatus::InProgress)->oldest('id')->first();
            if (! $submission) {
                $this->error('No in-progress demo submission available for the practice card.');

                return self::FAILURE;
            }

            $card = Card::factory()->for($submission)->repaired()->create([
                'name' => 'Moon Atlas practice card',
                'tcg' => Tcg::Other,
                'work_done' => 'Flattened the upper corner and documented the remaining edge wear.',
            ]);
        }

        foreach (['before', 'after'] as $stage) {
            $filename = "moon-atlas-{$stage}.jpg";
            if (! $card->media()->where('collection_name', Card::PHOTOS_COLLECTION)->where('file_name', $filename)->exists()) {
                $card->addMedia(database_path('seeders/fixtures/'.$filename))->preservingOriginal()
                    ->usingName(ucfirst($stage).' repair')->toMediaCollection(Card::PHOTOS_COLLECTION);
            }
        }

        return self::SUCCESS;
    }
}
