<?php

namespace App\Http\Controllers;

use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Models\WalletTransaction;
use Illuminate\Http\Request;

class AgentController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $wallet = $user->wallet;

        return view('agent.dashboard', ['wallet' => $wallet, 'stats' => ['total' => Shipment::where('user_id', $user->id)->count(),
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
        return view('shared.transactions', ['transactions' => WalletTransaction::where('wallet_id', $request->user()->wallet->id)->latest()->paginate(20), 'admin' => false]);
    }

    public function profile(Request $request)
    {
        return view('agent.profile', ['agent' => $request->user()->load('profile')]);
    }

    public function wallet(Request $request)
    {
        return view('agent.wallet', ['wallet' => $request->user()->wallet]);
    }

    public function future(string $feature)
    {
        return view('agent.future', compact('feature'));
    }
}
