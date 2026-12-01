<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('subscription_items');
        Schema::dropIfExists('subscriptions');

        if (Schema::hasIndex('teams', ['stripe_id'])) {
            Schema::table('teams', function (Blueprint $table): void {
                $table->dropIndex(['stripe_id']);
            });
        }

        $columns = array_intersect(['stripe_id', 'pm_type', 'pm_last_four', 'trial_ends_at'], Schema::getColumnListing('teams'));

        if ($columns !== []) {
            Schema::table('teams', function (Blueprint $table) use ($columns): void {
                $table->dropColumn(array_values($columns));
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table): void {
            $table->string('stripe_id')->nullable()->index();
            $table->string('pm_type')->nullable();
            $table->string('pm_last_four', 4)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
        });

        foreach (['2026_09_11_212351_create_subscriptions_table.php', '2026_09_11_212352_create_subscription_items_table.php'] as $file) {
            $migration = require __DIR__.'/'.$file;

            if (! $migration instanceof Migration || ! is_callable([$migration, 'up'])) {
                throw new RuntimeException("Unable to restore the billing schema using {$file}.");
            }

            $migration->up();
        }
    }
};
