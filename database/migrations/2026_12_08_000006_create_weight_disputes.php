<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('weight_disputes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained();
            $t->string('reference', 100);
            $t->unsignedBigInteger('amount_paise');
            $t->unsignedBigInteger('recovered_paise')->default(0);
            $t->text('reason');
            $t->foreignId('recorded_by')->constrained('users');
            $t->timestamps();
            $t->unique(['shipment_id', 'reference']);
        });
    }

    public function down(): void { Schema::dropIfExists('weight_disputes'); }
};
