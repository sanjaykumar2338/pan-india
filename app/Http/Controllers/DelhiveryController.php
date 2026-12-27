<?php

namespace App\Http\Controllers;

use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Services\Courier\BookingService;
use App\Services\Courier\CourierManager;
use App\Services\Courier\PickupLocationService;
use App\Services\Courier\PickupRequestService;
use App\Services\Wallet\WalletService;
use App\Services\Commission\AgentPrice;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DelhiveryController extends Controller
{
    private function bookingRules(): array
    {
        return [
            'destination_pincode' => 'required|regex:/^[1-9][0-9]{5}$/', 'weight_grams' => ['required', 'regex:/^\d{1,5}(?:\.\d{1,3})?$/D'], 'weight_unit' => 'nullable|in:gm,kg', 'shipping_mode' => 'nullable|in:surface,express',
            'length_cm' => 'required|integer|min:1|max:200', 'width_cm' => 'required|integer|min:1|max:200', 'height_cm' => 'required|integer|min:1|max:200'];
    }

    public function form(Request $request, CourierManager $manager, WalletService $wallets, PickupLocationService $locations)
    {
        $provider = CourierProvider::where('code', 'delhivery')->first();
        if ($provider) {
            $locations->ensure($request->user(), $provider);
        }
        $pickup = $provider ? $locations->select($request->user(), $provider) : null;

        $availablePickups = $provider ? $locations->authorized($request->user(), $provider)->get() : collect();
        $registeredPickups = $availablePickups->filter(fn ($location) => $location->status === 'registered' && filled($location->external_id));

        return view('agent.book-parcel', ['pickup' => $pickup, 'availablePickups' => $availablePickups, 'registeredPickups' => $registeredPickups, 'provider' => $provider, 'wallet' => $wallets->ensure($request->user()), 'availablePaise' => $wallets->available($wallets->ensure($request->user())), 'key' => (string) Str::uuid(), 'defaultMarginPaise' => AgentPrice::defaultPaise($request->user(), (int) $request->session()->get('wallet_quote_paise', 0))]);
    }

    public function quote(Request $request, BookingService $bookings)
    {
        $data = $request->validate($this->bookingRules() + ['pickup_location_id' => 'nullable|integer']);
        $options = $bookings->quoteOptions($request->user(), $data);
        $selected = $data['shipping_mode'] ?? 'surface';
        $quote = $options['modes'][$selected]['quote'] ?? null;
        $request->session()->put('wallet_quote_paise', $quote['total_paise'] ?? null);

        if ($request->expectsJson()) {
            return response()->json(['wallet_charge_paise' => $quote['total_paise'] ?? null, 'agent_commission_paise' => $quote ? AgentPrice::defaultPaise($request->user(), $quote['total_paise']) : null, 'weights' => $options['weights'], 'modes' => collect($options['modes'])->map(fn ($mode) => ['available' => $mode['available'], 'wallet_charge_paise' => $mode['quote']['total_paise'] ?? null, 'agent_commission_paise' => $mode['quote'] ? AgentPrice::defaultPaise($request->user(), $mode['quote']['total_paise']) : null, 'estimated_delivery_days' => $mode['estimated_delivery_days']])->all()]);
        }

        return back()->withInput();
    }

    public function book(Request $request, BookingService $bookings)
    {
        $data = $request->validate($this->bookingRules() + [
            'idempotency_key' => 'required|uuid', 'pickup_location_id' => 'nullable|integer', 'sender_name' => 'required|string|max:100', 'sender_mobile' => 'required|regex:/^[6-9][0-9]{9}$/',
            'recipient_name' => 'required|string|max:100', 'recipient_mobile' => 'required|regex:/^[6-9][0-9]{9}$/', 'destination_address' => 'required|string|max:500',
            'seller_gst_tin' => 'required|string|max:20', 'hsn_code' => 'required|string|max:20', 'invoice_reference' => 'required|string|max:100', 'product_description' => 'required|string|max:200', 'package_value_rupees' => 'required|integer|min:1|max:50000',
            'commission_override' => 'nullable|in:0,1',
            'agent_commission_rupees' => ['nullable', 'regex:/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D']]);
        if ($request->input('commission_override') === '1' || (! $request->exists('commission_override') && $request->filled('agent_commission_rupees'))) {
            $data['agent_commission_paise'] = AgentPrice::paise($data['agent_commission_rupees'] ?? null);
        }
        $shipment = $bookings->book($request->user(), $data);
        $request->session()->forget('wallet_quote_paise');

        if ($shipment->status !== 'booked') {
            return redirect()->route('agent.shipments')->with('error', 'Booking '.$shipment->reference.' is not confirmed. Current status: '.str_replace('_', ' ', $shipment->status).'. '.($shipment->reconciliation_note ?: 'Contact support before trying again.'));
        }

        return redirect()->route('agent.shipments')->with('status', 'Booking '.$shipment->reference.' confirmed.');
    }

    public function pickupForm(Request $request)
    {
        $provider = CourierProvider::where('code', 'delhivery')->first();
        $location = $provider ? CourierPickupLocation::where('user_id', $request->user()->id)
            ->where('courier_provider_id', $provider->id)->where('status', 'registered')
            ->whereNotNull('external_id')->where('external_id', '!=', '')->first() : null;

        $hasConfirmedAwb = $location && Shipment::where('user_id', $request->user()->id)
            ->where('courier_pickup_location_id', $location->id)
            ->where('status', 'booked')->whereNotNull('tracking_number')->where('tracking_number', '!=', '')->exists();

        return view('agent.pickup', ['location' => $location, 'hasConfirmedAwb' => $hasConfirmedAwb, 'requests' => PickupRequest::where('user_id', $request->user()->id)->latest()->paginate(20)]);
    }

    public function pickup(Request $request, PickupRequestService $pickups)
    {
        $data = $request->validate(['requested_date' => 'required|date_format:Y-m-d', 'requested_time' => 'required|date_format:H:i', 'package_count' => 'required|integer|min:1|max:1000']);
        $pickup = $pickups->request($request->user(), $data);

        if ($pickup->status !== 'scheduled') {
            return back()->with('error', 'Pickup '.$pickup->reference.' is not confirmed. '.($pickup->reconciliation_note ?: 'Contact support before trying again.'));
        }

        return back()->with('status', 'Pickup '.$pickup->reference.': '.str_replace('_', ' ', $pickup->status).'.');
    }
}
