<?php

namespace App\Http\Controllers;

use App\Http\Support\DisplayAmount;
use App\Models\Shipment;
use App\Services\Wallet\WeightDisputeService;
use Illuminate\Http\Request;

class WeightDisputeController extends Controller
{
    public function store(Request $request, Shipment $shipment, WeightDisputeService $service)
    {
        DisplayAmount::read($request, 'amount_rupees', 'amount_paise', ['min:0.01', 'max:1000000']);
        $data = $request->validate(['reference' => 'required|string|max:100', 'amount_paise' => 'required|integer|min:1|max:100000000', 'reason' => 'required|string|max:1000']);
        $dispute = $service->record($shipment, $data['reference'], (int) $data['amount_paise'], $data['reason'], $request->user()->id);
        return back()->with('status', $dispute->recovered_paise < $dispute->amount_paise ? 'Weight charge recorded. Insufficient balance; bookings blocked until the charge and reserve are restored.' : 'Weight charge recorded and deducted.');
    }
}
