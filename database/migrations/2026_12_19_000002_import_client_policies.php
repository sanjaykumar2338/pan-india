<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $drafts = json_decode(file_get_contents(__DIR__.'/policies/original-drafts.json'), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($drafts) {
            foreach ($drafts as $slug => $draft) {
                DB::table('system_settings')->insertOrIgnore(['key' => $slug, 'value' => '']);
                $current = DB::table('system_settings')->where('key', $slug)->lockForUpdate()->value('value');
                // Strict comparison avoids collation-dependent matches; the lock protects concurrent edits.
                if (! in_array($current, [$draft, '', null], true)) {
                    continue;
                }
                $updated = DB::table('system_settings')->where('key', $slug)
                    ->update(['value' => file_get_contents(__DIR__.'/policies/'.$slug.'.html')]);
                if ($updated) {
                    foreach (['format' => 'html', 'status' => 'final'] as $suffix => $value) {
                        DB::table('system_settings')->updateOrInsert(['key' => $slug.'_'.$suffix], ['value' => $value]);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        // Published legal content and subsequent admin edits must survive rollback.
    }
};
