<?php

namespace App\Http\Controllers;

use App\Models\CourierProvider;
use App\Services\Commission\CommissionCalculator;
use App\Services\Courier\DelhiveryProvider;
use App\Services\Courier\ShipmentWeight;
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
            $data = $request->validate(['pickup_location_id' => 'nullable|integer', 'origin' => 'required|regex:/^[1-9][0-9]{5}$/', 'destination' => 'required|regex:/^[1-9][0-9]{5}$/', 'weight_grams' => ['required', 'regex:/^\d{1,5}(?:\.\d{1,3})?$/D'], 'weight_unit' => 'nullable|in:gm,kg', 'length_cm' => 'required|integer|min:1|max:200', 'width_cm' => 'required|integer|min:1|max:200', 'height_cm' => 'required|integer|min:1|max:200', 'payment_mode' => 'required|in:Pre-paid']);
            $weights = ShipmentWeight::from($data);
            $input = $data;
            $provider = CourierProvider::where('code', 'delhivery')->whereNotNull('api_token')->first();
            if (! $provider) {
                $error = 'Delhivery is not configured for read-only calculation.';
            } else {
                try {
                    $serviceable = $courier->serviceable($provider, $data['origin']) && $courier->serviceable($provider, $data['destination']);
                    $rates = $serviceable ? $courier->estimateModes($provider, $data['origin'], $data['destination'], $weights['chargeable_weight_grams']) : ['surface' => null, 'express' => null];
                    $quote = ['serviceable' => $serviceable, 'weights' => $weights, 'modes' => collect($rates)->map(fn ($rate) => $rate ? ['quote' => $commission->quote($provider, $rate['charge_paise']), 'estimated_delivery_days' => $rate['estimated_delivery_days']] : null)->all()];
                } catch (Throwable $exception) {
                    $error = 'Delhivery calculator lookup failed.';
                }
            }
        }

        return view('admin.calculator', compact('quote', 'error', 'input', 'availablePickups'));
    }
}
