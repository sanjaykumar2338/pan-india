<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('agent_profiles', function (Blueprint $table) {
            $table->string('default_commission_type', 10)->default('fixed');
            $table->unsignedBigInteger('default_commission_fixed_paise')->default(0);
            $table->unsignedInteger('default_commission_basis_points')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('agent_profiles', fn (Blueprint $table) => $table->dropColumn(['default_commission_type', 'default_commission_fixed_paise', 'default_commission_basis_points']));
    }
};
