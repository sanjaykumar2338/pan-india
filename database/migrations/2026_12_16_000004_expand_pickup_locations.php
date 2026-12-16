<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_pickup_locations', function (Blueprint $table) {
            $table->dropUnique('courier_pickup_locations_user_id_courier_provider_id_unique');
            $table->foreignId('user_id')->nullable()->change();
            $table->string('name')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('pincode', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('courier_pickup_locations', function (Blueprint $table) {
            $table->dropColumn(['name', 'contact_person', 'phone', 'email', 'address', 'city', 'state', 'pincode']);
            $table->foreignId('user_id')->nullable(false)->change();
            $table->unique(['user_id', 'courier_provider_id']);
        });
    }
};
