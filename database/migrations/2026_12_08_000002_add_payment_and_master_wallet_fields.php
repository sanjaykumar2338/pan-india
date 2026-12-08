<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $t) {
            $t->bigInteger('hold_after_paise')->nullable();
            $t->bigInteger('available_after_paise')->nullable();
        });
        Schema::table('payment_transactions', function (Blueprint $t) {
            $t->string('order_id')->nullable()->unique();
            $t->string('payment_id')->nullable()->unique();
            $t->unique('external_id');
        });
        Schema::create('payment_webhook_events', function (Blueprint $t) {
            $t->id();
            $t->string('event_id')->unique();
            $t->string('event');
            $t->timestamps();
        });
        Schema::table('courier_providers', function (Blueprint $t) {
            $t->unsignedBigInteger('recorded_master_wallet_paise')->nullable();
            $t->timestamp('master_wallet_recorded_at')->nullable();
        });
        $now = now();
        foreach (DB::table('users')->where('role', 'agent')->where('status', 'active')->pluck('id') as $userId) {
            DB::table('wallets')->insertOrIgnore(['user_id' => $userId, 'balance_paise' => 0, 'security_hold_paise' => 0, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('courier_providers', fn (Blueprint $t) => $t->dropColumn(['recorded_master_wallet_paise', 'master_wallet_recorded_at']));
        Schema::dropIfExists('payment_webhook_events');
        Schema::table('wallet_transactions', fn (Blueprint $t) => $t->dropColumn(['hold_after_paise', 'available_after_paise']));
        Schema::table('payment_transactions', function (Blueprint $t) {
            $t->dropUnique(['external_id']);
            $t->dropUnique(['order_id']);
            $t->dropUnique(['payment_id']);
            $t->dropColumn(['order_id', 'payment_id']);
        });
    }
};
