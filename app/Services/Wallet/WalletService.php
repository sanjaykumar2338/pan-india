<?php

namespace App\Services\Wallet;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletService
{
    public function reservePaise(): int
    {
        return max(20000, (int) (SystemSetting::where('key', 'security_hold_paise')->value('value') ?? 20000));
    }

    public function minimumRechargePaise(): int
    {
        return max(50000, (int) (SystemSetting::where('key', 'minimum_recharge_paise')->value('value') ?? 50000));
    }

    public function ensure(User $agent): Wallet
    {
        if (! $agent->isActiveAgent()) {
            throw ValidationException::withMessages(['agent' => 'An approved agent is required.']);
        }

        return Wallet::firstOrCreate(['user_id' => $agent->id], ['balance_paise' => 0, 'security_hold_paise' => 0]);
    }

    public function available(Wallet $wallet): int
    {
        return max(0, (int) $wallet->balance_paise - (int) $wallet->security_hold_paise - $this->reservePaise());
    }

    public function apply(Wallet $wallet, string $type, int $amountPaise, string $reference, ?string $description = null): WalletTransaction
    {
        if ($amountPaise <= 0 || ! in_array($type, ['credit', 'debit', 'hold', 'release', 'refund'], true) || $reference === '') {
            throw ValidationException::withMessages(['wallet' => 'Invalid wallet operation.']);
        }

        return DB::transaction(function () use ($wallet, $type, $amountPaise, $reference, $description) {
            $locked = Wallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            if (WalletTransaction::where('reference', $reference)->exists()) {
                throw ValidationException::withMessages(['reference' => 'This transaction reference already exists.']);
            }
            $balance = (int) $locked->balance_paise;
            $hold = (int) $locked->security_hold_paise;
            if (in_array($type, ['debit', 'hold'], true) && $amountPaise > $this->available($locked)) {
                throw ValidationException::withMessages(['wallet' => 'Insufficient available balance. Recharge your wallet.']);
            }
            if ($type === 'release' && $amountPaise > $hold) {
                throw ValidationException::withMessages(['wallet' => 'Release exceeds held funds.']);
            }
            if (in_array($type, ['credit', 'refund'], true)) {
                $balance += $amountPaise;
            }
            if ($type === 'debit') {
                $balance -= $amountPaise;
            }
            if ($type === 'hold') {
                $hold += $amountPaise;
            }
            if ($type === 'release') {
                $hold -= $amountPaise;
            }
            $locked->update(['balance_paise' => $balance, 'security_hold_paise' => $hold]);

            return $locked->transactions()->create(['type' => $type, 'amount_paise' => $amountPaise, 'balance_after_paise' => $balance, 'hold_after_paise' => $hold, 'available_after_paise' => max(0, $balance - $hold - $this->reservePaise()), 'reference' => $reference, 'description' => $description]);
        }, 3);
    }
}
