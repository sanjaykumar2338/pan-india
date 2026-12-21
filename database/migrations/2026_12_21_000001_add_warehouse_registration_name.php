<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_pickup_locations', fn (Blueprint $table) => $table->string('warehouse_name')->nullable());
        DB::table('courier_pickup_locations')->whereNotNull('external_id')->update(['warehouse_name' => DB::raw('external_id')]);
        DB::table('courier_pickup_locations')->whereIn('status', ['registering', 'needs_reconciliation'])->whereNull('warehouse_name')->orderBy('id')->each(function ($location) {
            DB::table('courier_pickup_locations')->where('id', $location->id)->update(['warehouse_name' => $location->user_id ? 'PI-'.$location->user_id : $location->name,
                'status' => 'needs_reconciliation', 'last_error' => 'Verify the previous registration in Delhivery One before retrying.']);
        });
    }

    public function down(): void
    {
        Schema::table('courier_pickup_locations', fn (Blueprint $table) => $table->dropColumn('warehouse_name'));
    }
};
