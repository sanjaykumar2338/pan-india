<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = 'courier_pickup_locations';
        $indexes = collect(Schema::getIndexes($tableName));

        // MySQL may be using the composite unique index to support the user FK.
        // Add a left-prefix replacement before attempting to remove that index.
        $hasUserIndex = $indexes->contains(
            fn (array $index): bool => $index['columns'] === ['user_id']
        );

        if (! $hasUserIndex) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->index('user_id', 'courier_pickup_locations_user_id_index');
            });
        }

        $indexes = collect(Schema::getIndexes($tableName));
        $hasLegacyUniqueIndex = $indexes->contains(
            fn (array $index): bool => $index['name'] === 'courier_pickup_locations_user_id_courier_provider_id_unique'
        );

        if ($hasLegacyUniqueIndex) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropUnique('courier_pickup_locations_user_id_courier_provider_id_unique');
            });
        }

        $existingColumns = Schema::getColumnListing($tableName);

        Schema::table($tableName, function (Blueprint $table) use ($existingColumns): void {
            if (! in_array('name', $existingColumns, true)) {
                $table->string('name')->nullable();
            }
            if (! in_array('contact_person', $existingColumns, true)) {
                $table->string('contact_person')->nullable();
            }
            if (! in_array('phone', $existingColumns, true)) {
                $table->string('phone', 20)->nullable();
            }
            if (! in_array('email', $existingColumns, true)) {
                $table->string('email')->nullable();
            }
            if (! in_array('address', $existingColumns, true)) {
                $table->text('address')->nullable();
            }
            if (! in_array('city', $existingColumns, true)) {
                $table->string('city')->nullable();
            }
            if (! in_array('state', $existingColumns, true)) {
                $table->string('state')->nullable();
            }
            if (! in_array('pincode', $existingColumns, true)) {
                $table->string('pincode', 6)->nullable();
            }
        });

        $userColumn = collect(Schema::getColumns($tableName))
            ->firstWhere('name', 'user_id');

        if ($userColumn && ! ($userColumn['nullable'] ?? false)) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('user_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        $tableName = 'courier_pickup_locations';

        if (DB::table($tableName)->whereNull('user_id')->exists()) {
            throw new \RuntimeException('Cannot reverse pickup location expansion while business pickup locations exist.');
        }

        $newColumns = ['name', 'contact_person', 'phone', 'email', 'address', 'city', 'state', 'pincode'];
        $existingColumns = Schema::getColumnListing($tableName);
        $columnsToDrop = array_values(array_intersect($newColumns, $existingColumns));

        if ($columnsToDrop) {
            Schema::table($tableName, function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }

        $userColumn = collect(Schema::getColumns($tableName))
            ->firstWhere('name', 'user_id');

        if ($userColumn && ($userColumn['nullable'] ?? false)) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('user_id')->nullable(false)->change();
            });
        }

        $indexes = collect(Schema::getIndexes($tableName));
        $hasLegacyUniqueIndex = $indexes->contains(
            fn (array $index): bool => $index['name'] === 'courier_pickup_locations_user_id_courier_provider_id_unique'
        );

        if (! $hasLegacyUniqueIndex) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unique(['user_id', 'courier_provider_id']);
            });
        }
    }
};
