<?php

namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use App\Services\Payments\PaymentSettlement;
use App\Services\Payments\RazorpayService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class WalletRechargeController extends Controller
{
    public function create(Request $request, WalletService $wallets, RazorpayService $razorpay)
    {
        $data = $request->validate(['amount_rupees' => 'required|integer|min:500|max:1000000']);
        $amount = (int) $data['amount_rupees'] * 100;
        if ($amount < $wallets->minimumRechargePaise()) {
            return back()->withErrors(['amount_rupees' => 'Minimum recharge is ₹'.number_format($wallets->minimumRechargePaise() / 100, 2).'.']);
        }
        if (! $razorpay->configured()) {
            return back()->withErrors(['payment' => 'Razorpay recharge is not configured.']);
        }
        $wallets->ensure($request->user());
        $reference = 'recharge_'.Str::random(20);
        try {
            $order = $razorpay->createOrder($amount, $reference);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['payment' => 'Unable to start recharge. Please retry.']);
        }
        $payment = PaymentTransaction::create(['user_id' => $request->user()->id, 'reference' => $reference, 'status' => 'pending', 'amount_paise' => $amount, 'method' => 'razorpay', 'order_id' => $order['id']]);

        return view('agent.checkout', ['payment' => $payment, 'keyId' => config('services.razorpay.key_id')]);
    }

    public function callback(Request $request, RazorpayService $razorpay, PaymentSettlement $settlement)
    {
        $data = $request->validate(['razorpay_order_id' => 'required|string|max:100', 'razorpay_payment_id' => 'required|string|max:100', 'razorpay_signature' => 'required|string|max:256']);
        $payment = PaymentTransaction::where('order_id', $data['razorpay_order_id'])->where('user_id', $request->user()->id)->firstOrFail();
        if (! $razorpay->validCheckoutSignature($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature'])) {
            abort(403);
        }
        try {
            $verified = $razorpay->fetchPayment($data['razorpay_payment_id']);
            if (($verified['id'] ?? null) !== $data['razorpay_payment_id'] || ($verified['order_id'] ?? null) !== $payment->order_id || ($verified['status'] ?? null) !== 'captured') {
                return redirect()->route('agent.wallet')->with('status', 'Payment is awaiting capture. Your wallet will update after confirmation.');
            }
            $settlement->captured($payment->order_id, $data['razorpay_payment_id'], (int) ($verified['amount'] ?? 0), (string) ($verified['currency'] ?? ''));
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('agent.wallet')->withErrors(['payment' => 'Payment verification is pending. The webhook can complete your recharge.']);
        }

        return redirect()->route('agent.wallet')->with('status','Recharge completed.');
    }
}
