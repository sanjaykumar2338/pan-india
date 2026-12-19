<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Client-confirmed launch values; subsequent edits stay in Business Settings.
        foreach ([
            'public_brand' => 'ZUPOMNI',
            'public_phone' => '+919511731524',
            'public_whatsapp' => '919511731524',
            'public_email' => 'support@zupomni.com',
            'public_address' => 'Near Pulse Hospital, Tathawade Chowk, Pune, Maharashtra – 411033',
        ] as $key => $value) {
            DB::table('system_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
    }

    public function down(): void
    {
        // Retain business contact data, including any subsequent administrator edits.
    }
};
