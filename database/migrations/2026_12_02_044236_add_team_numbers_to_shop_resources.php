<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['service_waivers', 'submissions', 'customers', 'estimates', 'inquiries', 'payments', 'expenses', 'todos'];

    private const PARENTS = [
        'cards' => ['submissions', 'submission_id'],
        'shipments' => ['submissions', 'submission_id'],
        'card_treatments' => ['cards', 'card_id'],
        'card_repair_steps' => ['cards', 'card_id'],
        'media' => null,
        'card_photo_marks' => ['media', 'media_id'],
    ];

    public function up(): void
    {
        Schema::create('team_resource_counters', function (Blueprint $table): void {
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('resource', 64);
            $table->unsignedBigInteger('last_number');
            $table->primary(['team_id', 'resource']);
        });

        foreach ([...self::TABLES, ...array_keys(self::PARENTS)] as $resource) {
            if (array_key_exists($resource, self::PARENTS)) {
                Schema::table($resource, fn (Blueprint $table) => $table->unsignedBigInteger('team_id')->nullable());
                if (self::PARENTS[$resource] === null) {
                    foreach (['App\Models\Card' => 'cards', 'App\Models\Inquiry' => 'inquiries', 'App\Models\BusinessSettings' => 'business_settings'] as $type => $parent) {
                        DB::table('media')->where('model_type', $type)->update(['team_id' => DB::table($parent)->select('team_id')->whereColumn("$parent.id", 'media.model_id')]);
                    }
                } else {
                    [$parent, $foreignKey] = self::PARENTS[$resource];
                    DB::table($resource)->update(['team_id' => DB::table($parent)->select('team_id')->whereColumn("$parent.id", "$resource.$foreignKey")]);
                }
            }

            Schema::table($resource, function (Blueprint $table): void {
                $table->unsignedBigInteger('team_number')->nullable();
                $table->unique(['team_number', 'team_id']);
            });

            foreach (DB::table($resource)->whereNotNull('team_id')->distinct()->pluck('team_id') as $teamId) {
                $rows = DB::table($resource)->where('team_id', $teamId);
                $number = 0;
                foreach ($rows->select('id')->orderBy('created_at')->orderBy('id')->lazy() as $row) {
                    DB::table($resource)->where('id', $row->id)->update(['team_number' => ++$number]);
                }
                DB::table('team_resource_counters')->insert(['team_id' => $teamId, 'resource' => $resource, 'last_number' => $number]);
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse([...self::TABLES, ...array_keys(self::PARENTS)]) as $resource) {
            Schema::table($resource, function (Blueprint $table): void {
                $table->dropUnique(['team_number', 'team_id']);
                $table->dropColumn('team_number');
            });
            if (array_key_exists($resource, self::PARENTS)) {
                Schema::table($resource, fn (Blueprint $table) => $table->dropColumn('team_id'));
            }
        }
        Schema::drop('team_resource_counters');
    }
};
