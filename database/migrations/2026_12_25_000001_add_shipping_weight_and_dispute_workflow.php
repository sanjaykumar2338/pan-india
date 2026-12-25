<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $reserve = DB::table('system_settings')->where('key', 'security_hold_paise')->value('value');
        if ($reserve !== null && (int) $reserve < 30000) {
            DB::table('system_settings')->where('key', 'security_hold_paise')->update(['value' => '30000', 'updated_at' => now()]);
        }
        Schema::table('shipments', function (Blueprint $table) {
            $table->unsignedInteger('actual_weight_grams')->nullable();
            $table->unsignedInteger('volumetric_weight_grams')->nullable();
            $table->unsignedInteger('chargeable_weight_grams')->nullable();
            $table->string('shipping_mode', 10)->nullable();
        });
        Schema::table('weight_disputes', function (Blueprint $table) {
            $table->unsignedInteger('revised_weight_grams')->nullable();
            $table->string('status', 20)->default('settled');
            $table->string('proof_path')->nullable();
            $table->text('agent_comment')->nullable();
            $table->text('review_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('resolved_at')->nullable();
            $table->index(['shipment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('weight_disputes', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropIndex(['shipment_id', 'status']);
            $table->dropColumn(['revised_weight_grams', 'status', 'proof_path', 'agent_comment', 'review_reason', 'reviewed_by', 'resolved_at']);
        });
        Schema::table('shipments', fn (Blueprint $table) => $table->dropColumn(['actual_weight_grams', 'volumetric_weight_grams', 'chargeable_weight_grams', 'shipping_mode']));
    }
};
