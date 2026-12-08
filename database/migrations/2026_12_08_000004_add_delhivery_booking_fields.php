<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_providers', fn (Blueprint $t) => $t->string('client_name')->nullable());
        Schema::table('shipments', function (Blueprint $t) {
            $t->string('idempotency_key')->nullable()->unique();
            $t->foreignId('courier_pickup_location_id')->nullable()->constrained();
            $t->string('sender_name')->nullable();
            $t->string('sender_mobile', 20)->nullable();
            $t->unsignedInteger('length_cm')->nullable();
            $t->unsignedInteger('width_cm')->nullable();
            $t->unsignedInteger('height_cm')->nullable();
            $t->string('seller_gst_tin', 20)->nullable();
            $t->string('hsn_code', 20)->nullable();
            $t->string('product_description')->nullable();
            $t->string('invoice_reference')->nullable();
            $t->unsignedBigInteger('package_value_paise')->nullable();
            $t->unsignedBigInteger('base_rate_paise')->nullable();
            $t->string('reconciliation_note')->nullable();
        });
        $delhivery = DB::table('courier_providers')->where('code', 'delhivery')->first();
        if ($delhivery) {
            $now = now();
            foreach (DB::table('users')->where('role', 'agent')->where('status', 'active')->pluck('id') as $userId) {
                DB::table('courier_pickup_locations')->insertOrIgnore(['user_id' => $userId, 'courier_provider_id' => $delhivery->id, 'status' => 'not_registered', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        Schema::table('pickup_requests', function (Blueprint $t) {
            $t->string('reference')->nullable()->unique();
            $t->foreignId('courier_provider_id')->nullable()->constrained();
            $t->string('active_key')->nullable()->unique();
            $t->time('requested_time')->nullable();
            $t->unsignedInteger('package_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('courier_providers', fn (Blueprint $t) => $t->dropColumn('client_name'));
        Schema::table('pickup_requests', fn (Blueprint $t) => $t->dropConstrainedForeignId('courier_provider_id'));
        Schema::table('pickup_requests', fn (Blueprint $t) => $t->dropColumn(['reference', 'active_key', 'requested_time', 'package_count']));
        Schema::table('shipments', fn (Blueprint $t) => $t->dropConstrainedForeignId('courier_pickup_location_id'));
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn(['idempotency_key', 'sender_name', 'sender_mobile', 'length_cm', 'width_cm', 'height_cm', 'base_rate_paise', 'reconciliation_note', 'seller_gst_tin', 'hsn_code', 'product_description', 'invoice_reference', 'package_value_paise']));
    }
};
