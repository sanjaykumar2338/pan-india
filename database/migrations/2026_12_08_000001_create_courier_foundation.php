<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('agent')->index();
            $t->string('status', 20)->default('pending')->index();
            $t->string('mobile', 20)->nullable()->unique();
        });
        Schema::create('agent_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('shop_name');
            $t->text('shop_address');
            $t->string('city');
            $t->string('state');
            $t->string('pincode', 10);
            $t->timestamps();
        });
        Schema::create('agent_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30);
            $t->string('path');
            $t->string('original_name');
            $t->timestamps();
            $t->unique(['user_id', 'type']);
        });
        Schema::create('courier_providers', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->boolean('enabled')->default(false);
            $t->text('api_token')->nullable();
            $t->string('environment', 20)->default('sandbox');
            $t->string('connection_status', 30)->default('not_connected');
            $t->unsignedBigInteger('master_wallet_alert_paise')->default(200000);
            $t->timestamps();
        });
        Schema::create('courier_pickup_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('courier_provider_id')->constrained();
            $t->string('status', 30)->default('not_registered');
            $t->string('external_id')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamp('registered_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'courier_provider_id']);
        });
        Schema::create('commission_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('courier_provider_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('type', 20)->default('fixed');
            $t->unsignedBigInteger('fixed_paise')->default(0);
            $t->unsignedInteger('percentage_basis_points')->default(0);
            $t->timestamps();
        });
        Schema::create('wallets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->bigInteger('balance_paise')->default(0);
            $t->bigInteger('security_hold_paise')->default(0);
            $t->timestamps();
        });
        Schema::create('wallet_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('wallet_id')->constrained();
            $t->string('type', 30);
            $t->bigInteger('amount_paise');
            $t->bigInteger('balance_after_paise');
            $t->string('reference')->nullable()->unique();
            $t->text('description')->nullable();
            $t->timestamps();
            $t->index(['wallet_id', 'created_at']);
        });
        Schema::create('shipments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('courier_provider_id')->nullable()->constrained();
            $t->string('reference')->unique();
            $t->string('direction', 10);
            $t->string('status', 30)->default('draft');
            $t->string('tracking_number')->nullable()->unique();
            $t->string('recipient_name');
            $t->string('recipient_mobile', 20)->nullable();
            $t->text('destination_address')->nullable();
            $t->string('destination_pincode', 10)->nullable();
            $t->unsignedInteger('weight_grams')->nullable();
            $t->unsignedBigInteger('quoted_amount_paise')->nullable();
            $t->unsignedBigInteger('commission_paise')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('shipment_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->string('status', 30);
            $t->text('description')->nullable();
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->index(['shipment_id', 'occurred_at']);
        });
        Schema::create('pickup_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('courier_pickup_location_id')->nullable()->constrained();
            $t->string('status', 30)->default('draft');
            $t->date('requested_date')->nullable();
            $t->string('external_id')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        Schema::create('payment_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('reference')->unique();
            $t->string('status', 30)->default('pending');
            $t->unsignedBigInteger('amount_paise');
            $t->string('method', 30)->nullable();
            $t->string('external_id')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('system_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value');
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action');
            $t->string('subject_type')->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'system_settings', 'payment_transactions', 'pickup_requests', 'shipment_events', 'shipments', 'wallet_transactions', 'wallets', 'commission_settings', 'courier_pickup_locations', 'courier_providers', 'agent_documents', 'agent_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'status', 'mobile']));
    }
};
