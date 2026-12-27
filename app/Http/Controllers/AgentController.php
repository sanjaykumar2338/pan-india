<?php

namespace App\Http\Controllers;

use App\Models\InwardParcel;
use App\Models\ParcelHandover;
use App\Models\PaymentTransaction;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Models\WalletTransaction;
use App\Services\Payments\RazorpayService;
use App\Services\Reporting\DashboardActivity;
use App\Services\Wallet\WalletService;
use Illuminate\Http\Request;
use App\Services\Commission\AgentPrice;

class AgentController extends Controller
{
    public function dashboard(Request $request, WalletService $wallets, DashboardActivity $activity)
    {
        $user = $request->user();
        $wallet = $wallets->ensure($user);

        return view('agent.dashboard', ['series' => $activity->series($user->id), 'wallet' => $wallet, 'availablePaise' => $wallets->available($wallet), 'reservePaise' => $wallets->reservePaise(), 'stats' => ['total' => Shipment::where('user_id', $user->id)->where('status', 'booked')->count(),
            'inward' => InwardParcel::where('user_id', $user->id)->count(),
            'outward' => ParcelHandover::where('user_id', $user->id)->count(),
            'pickups' => PickupRequest::where('user_id', $user->id)->whereIn('status', ['pending', 'scheduled'])->count()],
            'shipments' => Shipment::where('user_id', $user->id)->latest()->limit(5)->get(),
            'recentInward' => InwardParcel::where('user_id', $user->id)->latest()->limit(5)->get(),
            'recentHandovers' => ParcelHandover::where('user_id', $user->id)->latest()->limit(5)->get()]);
    }

    public function shipments(Request $request)
    {
        $filters = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'status' => 'nullable|in:reserved,needs_reconciliation,booked,failed']);
        $query = Shipment::with('weightDisputes')->where('user_id', $request->user()->id);
        if (! empty($filters['from'])) { $query->whereDate('created_at', '>=', $filters['from']); }
        if (! empty($filters['to'])) { $query->whereDate('created_at', '<=', $filters['to']); }
        if (! empty($filters['status'])) { $query->where('status', $filters['status']); }
        return view('shared.shipments', ['shipments' => $query->latest()->paginate(20)->withQueryString(), 'admin' => false, 'filters' => $filters]);
    }

    public function transactions(Request $request)
    {
        return view('shared.transactions', ['transactions' => WalletTransaction::where('wallet_id', app(WalletService::class)->ensure($request->user())->id)->latest()->paginate(20), 'admin' => false]);
    }

    public function profile(Request $request)
    {
        return view('agent.profile', ['agent' => $request->user()->load('profile')]);
    }

    public function updateCommission(Request $request)
    {
        $data = $request->validate([
            'default_commission_type' => 'required|in:fixed,percentage',
            'default_commission_value' => ['required', 'regex:/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D'],
        ]);
        $value = AgentPrice::paise($data['default_commission_value']);
        if ($data['default_commission_type'] === 'percentage' && $value > 10000) {
            return back()->withErrors(['default_commission_value' => 'Percentage cannot exceed 100%.'])->withInput();
        }
        $request->user()->profile()->update([
            'default_commission_type' => $data['default_commission_type'],
            'default_commission_fixed_paise' => $data['default_commission_type'] === 'fixed' ? $value : 0,
            'default_commission_basis_points' => $data['default_commission_type'] === 'percentage' ? $value : 0,
        ]);

        return back()->with('status', 'Default commission saved.');
    }

    public function wallet(Request $request, WalletService $wallets, RazorpayService $razorpay)
    {
        $wallet = $wallets->ensure($request->user());

        return view('agent.wallet', ['wallet' => $wallet, 'availablePaise' => $wallets->available($wallet), 'reservePaise' => $wallets->reservePaise(), 'minimumPaise' => $wallets->minimumRechargePaise(), 'paymentEnabled' => $razorpay->configured(), 'transactions' => $wallet->transactions()->latest()->paginate(20), 'payments' => PaymentTransaction::where('user_id', $request->user()->id)->latest()->limit(10)->get()]);
    }

    public function future(string $feature)
    {
        return redirect()->route(match ($feature) {
            'inward-entry' => 'agent.inward', 'outward-entry' => 'agent.outward', 'pickup-manifest' => 'agent.pickup-request', 'print-labels' => 'agent.labels'
        });
    }
}
