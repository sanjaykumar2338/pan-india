<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class RazorpayService
{
    public function configured(): bool
    {
        $c = config('services.razorpay');

        return (bool) ($c['key_id'] && $c['key_secret'] && $c['webhook_secret'] && ($c['mode'] === 'test' || ($c['mode'] === 'live' && $c['live_enabled'])) && str_starts_with($c['key_id'], $c['mode'] === 'live' ? 'rzp_live_' : 'rzp_test_'));
    }

    public function createOrder(int $amountPaise, string $receipt): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Razorpay is not configured.');
        }
        $r = Http::withBasicAuth(config('services.razorpay.key_id'), config('services.razorpay.key_secret'))->timeout(15)->post('https://api.razorpay.com/v1/orders', ['amount' => $amountPaise, 'currency' => 'INR', 'receipt' => $receipt]);
        if (! $r->successful() || ! is_string($r->json('id')) || $r->json('amount') !== $amountPaise || $r->json('currency') !== 'INR') {
            throw new RuntimeException('Razorpay order creation failed.');
        }

        return $r->json();
    }

    public function fetchPayment(string $paymentId): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Razorpay is not configured.');
        }
        $r = Http::withBasicAuth(config('services.razorpay.key_id'), config('services.razorpay.key_secret'))->timeout(15)->get('https://api.razorpay.com/v1/payments/'.rawurlencode($paymentId));
        if (! $r->successful()) {
            throw new RuntimeException('Unable to verify Razorpay payment.');
        }

        return $r->json();
    }

    public function validCheckoutSignature(string $orderId, string $paymentId, string $signature): bool
    {
        return $this->configured() && hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, config('services.razorpay.key_secret')), $signature);
    }

    public function validWebhook(string $body, string $signature): bool
    {
        return $this->configured() && hash_equals(hash_hmac('sha256', $body, config('services.razorpay.webhook_secret')), $signature);
    }
}
