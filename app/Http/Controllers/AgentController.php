<?php

namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Models\WalletTransaction;
use App\Services\Payments\RazorpayService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\Request;

class AgentController extends Controller
{
    public function dashboard(Request $request, WalletService $wallets)
    {
        $user = $request->user();
        $wallet = $wallets->ensure($user);

        return view('agent.dashboard', ['wallet' => $wallet, 'availablePaise' => $wallets->available($wallet), 'reservePaise' => $wallets->reservePaise(), 'stats' => ['total' => Shipment::where('user_id', $user->id)->count(),
            'inward' => Shipment::where('user_id', $user->id)->where('direction', 'inward')->count(),
            'outward' => Shipment::where('user_id', $user->id)->where('direction', 'outward')->count(),
            'pickups' => PickupRequest::where('user_id', $user->id)->where('status', 'pending')->count()],
            'shipments' => Shipment::where('user_id', $user->id)->latest()->limit(5)->get()]);
    }

    public function shipments(Request $request)
    {
        return view('shared.shipments', ['shipments' => Shipment::where('user_id', $request->user()->id)->latest()->paginate(20), 'admin' => false]);
    }

    public function transactions(Request $request)
    {
        return view('shared.transactions', ['transactions' => WalletTransaction::where('wallet_id', app(WalletService::class)->ensure($request->user())->id)->latest()->paginate(20), 'admin' => false]);
    }

    public function profile(Request $request)
    {
        return view('agent.profile', ['agent' => $request->user()->load('profile')]);
    }

    public function wallet(Request $request, WalletService $wallets, RazorpayService $razorpay)
    {
        $wallet = $wallets->ensure($request->user());

        return view('agent.wallet', ['wallet' => $wallet, 'availablePaise' => $wallets->available($wallet), 'reservePaise' => $wallets->reservePaise(), 'minimumPaise' => $wallets->minimumRechargePaise(), 'paymentEnabled' => $razorpay->configured(), 'transactions' => $wallet->transactions()->latest()->paginate(20), 'payments' => PaymentTransaction::where('user_id', $request->user()->id)->latest()->limit(10)->get()]);
    }

    public function future(string $feature)
    {
        return view('agent.future', compact('feature'));
    }
}
