<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    protected $table = 'wallet_transactions';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Wallet ledger entries are immutable.'));
        static::deleting(fn () => throw new \LogicException('Wallet ledger entries are immutable.'));
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}
