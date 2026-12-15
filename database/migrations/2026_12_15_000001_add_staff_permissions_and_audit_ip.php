<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->json('permissions')->nullable()->after('status'));
        Schema::table('audit_logs', fn (Blueprint $t) => $t->ipAddress('ip_address')->nullable()->after('subject_id'));
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropColumn('ip_address'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('permissions'));
    }
};
