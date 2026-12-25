<?php

namespace App\Services\Wallet;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WeightDispute;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletService
{
    public function reservePaise(): int
    {
        return max(30000, (int) (SystemSetting::where('key', 'security_hold_paise')->value('value') ?? 30000));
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
        if (WeightDispute::where('status', 'settled')->whereHas('shipment', fn ($q) => $q->where('user_id', $wallet->user_id))->whereColumn('recovered_paise', '<', 'amount_paise')->exists()) {
            return 0;
        }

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

            $entry = $locked->transactions()->create(['type' => $type, 'amount_paise' => $amountPaise, 'balance_after_paise' => $balance, 'hold_after_paise' => $hold, 'available_after_paise' => max(0, $balance - $hold - $this->reservePaise()), 'reference' => $reference, 'description' => $description]);
            if (in_array($type, ['credit', 'refund'], true)) {
                $this->recoverWeightDisputes($locked);
            }

            return $entry;
        }, 3);
    }

    public function recoverWeightDisputes(Wallet $wallet): void
    {
        DB::transaction(function () use ($wallet) {
            $locked = Wallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();
            $disputes = WeightDispute::whereHas('shipment', fn ($q) => $q->where('user_id', $locked->user_id))
                ->where('status', 'settled')->whereColumn('recovered_paise', '<', 'amount_paise')->orderBy('id')->lockForUpdate()->get();
            foreach ($disputes as $dispute) {
                $remaining = (int) $dispute->amount_paise - (int) $dispute->recovered_paise;
                $amount = min($remaining, max(0, (int) $locked->balance_paise - (int) $locked->security_hold_paise));
                if ($amount === 0) { break; }
                $balance = (int) $locked->balance_paise - $amount;
                $locked->update(['balance_paise' => $balance]);
                $locked->transactions()->create(['type' => 'weight_dispute', 'amount_paise' => $amount,
                    'balance_after_paise' => $balance, 'hold_after_paise' => $locked->security_hold_paise,
                    'available_after_paise' => max(0, $balance - $locked->security_hold_paise - $this->reservePaise()),
                    'reference' => 'weight-dispute:'.$dispute->id.':'.($dispute->recovered_paise + $amount),
                    'description' => 'Weight adjustment '.$dispute->reference]);
                $dispute->increment('recovered_paise', $amount);
            }
        }, 3);
    }
}
