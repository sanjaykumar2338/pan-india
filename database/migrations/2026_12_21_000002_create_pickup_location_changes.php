<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_location_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_pickup_location_id')->constrained();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->unsignedBigInteger('active_location_id')->nullable()->unique();
            $table->string('warehouse_name');
            $table->string('provider_environment');
            $table->json('previous_details');
            $table->json('proposed_details');
            $table->string('status')->default('pending')->index();
            $table->text('last_error')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('sync_started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        // Older versions stored untrusted courier text; discard it on upgrade.
        DB::table('courier_pickup_locations')->whereNotNull('last_error')->update([
            'last_error' => 'Previous registration was not confirmed. Review the details and verify the warehouse in Delhivery One before retrying.',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_location_changes');
    }
};
