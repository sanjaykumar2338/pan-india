<?php

namespace App\Services\Payments;

use App\Models\PaymentTransaction;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentSettlement
{
    public function __construct(private WalletService $wallets) {}

    public function captured(string $orderId, string $paymentId, int $amountPaise, string $currency): void
    {
        DB::transaction(function () use ($orderId, $paymentId, $amountPaise, $currency) {
            $payment = PaymentTransaction::where('order_id', $orderId)->lockForUpdate()->first();
            if (! $payment || $currency !== 'INR' || (int) $payment->amount_paise !== $amountPaise) {
                throw ValidationException::withMessages(['payment' => 'Payment does not match the recharge order.']);
            }
            if ($payment->status === 'completed') {
                if ($payment->payment_id !== $paymentId) {
                    throw ValidationException::withMessages(['payment' => 'Order was completed with another payment.']);
                }

return;
            }
            if (PaymentTransaction::where('payment_id', $paymentId)->whereKeyNot($payment->id)->exists()) {
                throw ValidationException::withMessages(['payment' => 'Payment was already used.']);
            }
            $wallet = $this->wallets->ensure($payment->user);
            $this->wallets->apply($wallet, 'credit', $amountPaise, 'razorpay:'.$paymentId, 'Verified Razorpay recharge');
            $payment->update(['status' => 'completed', 'payment_id' => $paymentId, 'external_id' => $paymentId]);
        }, 3);
    }
}
