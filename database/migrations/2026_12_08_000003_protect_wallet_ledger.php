<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER wallet_transactions_no_update BEFORE UPDATE ON wallet_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet ledger is immutable'");
            DB::unprepared("CREATE TRIGGER wallet_transactions_no_delete BEFORE DELETE ON wallet_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Wallet ledger is immutable'");
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER wallet_transactions_no_update BEFORE UPDATE ON wallet_transactions BEGIN SELECT RAISE(ABORT, 'Wallet ledger is immutable'); END");
            DB::unprepared("CREATE TRIGGER wallet_transactions_no_delete BEFORE DELETE ON wallet_transactions BEGIN SELECT RAISE(ABORT, 'Wallet ledger is immutable'); END");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS wallet_transactions_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS wallet_transactions_no_delete');
    }
};
