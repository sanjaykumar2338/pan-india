<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inward_parcels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('awb', 40);
            $t->string('sender_name');
            $t->string('sender_mobile', 20)->nullable();
            $t->string('receiver_name');
            $t->string('receiver_mobile', 20)->nullable();
            $t->text('receiver_address')->nullable();
            $t->unsignedInteger('weight_grams');
            $t->date('received_date');
            $t->string('status', 30)->default('received');
            $t->timestamps();
            $t->unique(['user_id', 'awb']);
            $t->index(['user_id', 'received_date']);
        });
        Schema::create('parcel_handovers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('shipment_id')->unique()->constrained();
            $t->foreignId('pickup_request_id')->constrained();
            $t->string('awb', 40);
            $t->dateTime('handed_at');
            $t->string('status', 30)->default('handed_over');
            $t->timestamps();
            $t->index(['user_id', 'handed_at']);
        });
        Schema::table('shipments', fn (Blueprint $t) => $t->unsignedBigInteger('retail_charge_paise')->nullable());
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn('retail_charge_paise'));
        Schema::dropIfExists('parcel_handovers');
        Schema::dropIfExists('inward_parcels');
    }
};
