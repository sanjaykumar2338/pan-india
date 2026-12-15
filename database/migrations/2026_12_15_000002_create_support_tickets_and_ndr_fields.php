<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('subject', 160);
            $t->string('category', 50);
            $t->text('message');
            $t->string('awb', 40)->nullable();
            $t->string('status', 30)->default('open')->index();
            $t->text('admin_reply')->nullable();
            $t->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('shipments', function (Blueprint $t) {
            $t->string('failure_reason')->nullable();
            $t->text('delivery_remarks')->nullable();
            $t->string('latest_tracking_status')->nullable();
            $t->string('ndr_status', 30)->nullable()->index();
            $t->string('rto_status', 30)->nullable()->index();
            $t->timestamp('reattempt_requested_at')->nullable();
            $t->string('reattempt_reference')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn(['failure_reason', 'delivery_remarks', 'latest_tracking_status', 'ndr_status', 'rto_status', 'reattempt_requested_at', 'reattempt_reference']));
        Schema::dropIfExists('support_tickets');
    }
};
