<?php

namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use App\Services\Payments\PaymentSettlement;
use App\Services\Payments\RazorpayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, RazorpayService $razorpay, PaymentSettlement $settlement)
    {
        if (! $razorpay->validWebhook($request->getContent(), (string) $request->header('X-Razorpay-Signature', ''))) {
            abort(403);
        }
        $eventId = $request->header('X-Razorpay-Event-Id');
        $data = $request->json()->all();
        if (! is_string($eventId) || $eventId === '' || ! is_string($data['event'] ?? null)) {
            abort(400);
        }
        $entity = $data['payload']['payment']['entity'] ?? [];
        if (in_array($data['event'], ['payment.captured', 'payment.failed'], true) && (! is_array($entity) || ! is_string($entity['order_id'] ?? null) || ! is_string($entity['id'] ?? null))) {
            abort(400);
        }
        try {
            DB::transaction(function () use ($eventId, $data, $entity, $settlement) {
                if (DB::table('payment_webhook_events')->where('event_id', $eventId)->exists()) {
                    return;
                }
                if ($data['event'] === 'payment.captured') {
                    if (($entity['status'] ?? null) !== 'captured' || ! is_int($entity['amount'] ?? null)) {
                        throw ValidationException::withMessages(['payment' => 'Invalid capture event.']);
                    }
                    $settlement->captured($entity['order_id'], $entity['id'], $entity['amount'], (string) ($entity['currency'] ?? ''));
                } elseif ($data['event'] === 'payment.failed') {
                    PaymentTransaction::where('order_id', $entity['order_id'])->where('status', 'pending')->update(['status' => 'failed']);
                }
                DB::table('payment_webhook_events')->insert(['event_id' => $eventId, 'event' => $data['event'], 'created_at' => now(), 'updated_at' => now()]);
            }, 3);
        } catch (ValidationException $e) {
            return response()->json(['error' => 'Payment event rejected.'], 422);
        }

        return response()->json(['ok' => true]);
    }
}
