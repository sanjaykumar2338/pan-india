<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['support_ticket_id', 'created_at']);
        });

        $now = now();
        foreach (DB::table('support_tickets')->get() as $ticket) {
            if ($ticket->message !== null && $ticket->message !== '') {
                DB::table('support_ticket_messages')->insert([
                    'support_ticket_id' => $ticket->id,
                    'user_id' => $ticket->user_id,
                    'body' => $ticket->message,
                    'created_at' => $ticket->created_at ?? $now,
                    'updated_at' => $ticket->updated_at ?? $now,
                ]);
            }

            if ($ticket->admin_reply !== null && $ticket->admin_reply !== '' && $ticket->replied_by) {
                DB::table('support_ticket_messages')->insert([
                    'support_ticket_id' => $ticket->id,
                    'user_id' => $ticket->replied_by,
                    'body' => $ticket->admin_reply,
                    'created_at' => $ticket->updated_at ?? $now,
                    'updated_at' => $ticket->updated_at ?? $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_messages');
    }
};
