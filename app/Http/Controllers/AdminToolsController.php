<?php

namespace App\Http\Controllers;

use App\Models\CourierProvider;
use App\Services\Commission\CommissionCalculator;
use App\Services\Courier\DelhiveryProvider;
use Illuminate\Http\Request;
use Throwable;

class AdminToolsController extends Controller
{
    public function calculator(Request $request, DelhiveryProvider $courier, CommissionCalculator $commission)
    {
        $quote = null;
        $error = null;
        $input = [];
        $pickupProvider = CourierProvider::where('code', 'delhivery')->first();
        $locations = app(\App\Services\Courier\PickupLocationService::class);
        $availablePickups = $pickupProvider ? $locations->authorized($request->user(), $pickupProvider)->get() : collect();
        if ($request->isMethod('post')) {
            $selection = $request->validate(['pickup_location_id' => 'nullable|integer']);
            if (! empty($selection['pickup_location_id'])) {
                abort_unless($pickupProvider, 422);
                $pickup = $locations->select($request->user(), $pickupProvider, $selection['pickup_location_id']);
                $request->merge(['origin' => $pickup->pincode]);
            }
            $data = $request->validate(['pickup_location_id' => 'nullable|integer', 'origin' => 'required|regex:/^[1-9][0-9]{5}$/', 'destination' => 'required|regex:/^[1-9][0-9]{5}$/', 'weight_grams' => 'required|integer|min:1|max:30000', 'length_cm' => 'required|integer|min:1|max:500', 'width_cm' => 'required|integer|min:1|max:500', 'height_cm' => 'required|integer|min:1|max:500', 'payment_mode' => 'required|in:Pre-paid']);
            $input = $data;
            $provider = CourierProvider::where('code', 'delhivery')->whereNotNull('api_token')->first();
            if (! $provider) {
                $error = 'Delhivery is not configured for read-only calculation.';
            } else {
                try {
                    $serviceable = $courier->serviceable($provider, $data['origin']) && $courier->serviceable($provider, $data['destination']);
                    $base = $serviceable ? $courier->estimate($provider, $data['origin'], $data['destination'], $data['weight_grams']) : 0;
                    $quote = ['serviceable' => $serviceable, 'base_paise' => $base, 'commission' => $serviceable ? $commission->quote($provider, $base) : null, 'dimensions' => [$data['length_cm'], $data['width_cm'], $data['height_cm']]];
                } catch (Throwable $exception) {
                    $error = 'Delhivery calculator lookup failed.';
                }
            }
        }

        return view('admin.calculator', compact('quote', 'error', 'input', 'availablePickups'));
    }
}
