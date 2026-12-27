@extends('layouts.app')
@section('title','Book parcel')
@section('content')
<h1 class="mb-4 text-2xl font-bold">Book a Delhivery parcel</h1>
<p class="mb-4 text-sm text-slate-600">Pickup shop: {{ $pickup?->display_name }} &middot; Registration: {{ $pickup?->registration_label ?? 'Pending' }} &middot; Available wallet &#8377;{{ number_format($availablePaise/100,2) }}</p>
@if($pickup?->last_error)<p class="notice notice-error mb-4">{{ $pickup->last_error }}</p>@endif
@if(!$provider?->enabled || !$provider?->api_token || !$provider?->client_name || $registeredPickups->isEmpty() || !app(\App\Services\Courier\CourierManager::class)->provider('delhivery')->supportsLiveBooking())
<div class="card mb-4 text-sm text-amber-900">Booking requires a registered warehouse and enabled courier configuration. You can still check rates without warehouse registration or wallet funds.</div>
@endif
<form class="card mb-5 grid gap-4 sm:grid-cols-2" method="post" action="{{ route('agent.book-parcel.quote') }}" x-data="rateQuote" @submit.prevent="calculate($event)">
@csrf
<h2 class="sm:col-span-2 font-semibold">Check serviceability and estimated charge</h2>
@include('shared.pickup-select', ['choices' => $availablePickups, 'selectedId' => old('pickup_location_id', $pickup?->id), 'manualOrigin' => false])
<label>Destination pincode<input class="field" type="text" name="destination_pincode" inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" data-digit-limit="6" value="{{ old('destination_pincode') }}" required></label>
@include('shared.weight-inputs')
<div class="sm:col-span-2"><button class="btn" :disabled="loading" x-text="loading ? 'Calculating…' : 'Calculate'">Calculate</button><p class="mt-2 text-sm text-red-700" x-show="error" x-text="error"></p></div>
<div class="sm:col-span-2 grid gap-3 sm:grid-cols-2"><template x-for="mode in ['surface','express']" :key="mode"><div class="rounded-lg border p-3 text-sm"><strong x-text="mode === 'surface' ? 'Surface' : 'Express / Air'"></strong><template x-if="modes?.[mode]?.available"><div><p>Courier Rate (Wallet Deduction): ₹<span x-text="money(modes[mode].wallet_charge_paise)"></span></p><p>Agent commission: ₹<span x-text="money(modes[mode].agent_commission_paise)"></span></p><p>Final customer price: ₹<span x-text="money(modes[mode].wallet_charge_paise + modes[mode].agent_commission_paise)"></span></p><p x-show="modes[mode].estimated_delivery_days">Estimated delivery: <span x-text="modes[mode].estimated_delivery_days"></span> days</p></div></template><p x-show="!modes?.[mode]?.available" class="text-slate-500">Unavailable</p></div></template></div><p class="sm:col-span-2 text-xs text-slate-500">Rates are estimates. Booking recalculates the selected mode and chargeable weight.</p>
</form>
<form class="card grid gap-4 sm:grid-cols-2" method="post" data-confirm="Reserve wallet funds and submit this parcel for booking?" action="{{ route('agent.book-parcel.store') }}" x-data="bookingPrice(@js(session('wallet_quote_paise')), {{ (int) (auth()->user()->profile?->default_commission_fixed_paise ?? 0) }}, {{ (int) (auth()->user()->profile?->default_commission_basis_points ?? 0) }}, @js(old('commission_override', '0') === '1'), @js(old('agent_commission_rupees', number_format($defaultMarginPaise/100, 2, '.', ''))))" @wallet-quote.window="setModes($event.detail.modes)">
@csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key',$key) }}">
<h2 class="sm:col-span-2 font-semibold">Parcel details</h2>
@include('shared.pickup-select', ['choices' => $registeredPickups, 'selectedId' => old('pickup_location_id', $registeredPickups->first()?->id), 'manualOrigin' => false])
@foreach(['sender_name'=>'Sender name','sender_mobile'=>'Sender mobile','recipient_name'=>'Receiver name','recipient_mobile'=>'Receiver mobile','destination_address'=>'Receiver address','destination_pincode'=>'Destination pincode','product_description'=>'Product description','package_value_rupees'=>'Parcel value (INR)','seller_gst_tin'=>'Seller GSTIN','hsn_code'=>'HSN code','invoice_reference'=>'Invoice reference'] as $name=>$label)
<label class="{{ $name==='destination_address'?'sm:col-span-2':'' }}">{{ $label }}<input class="field" name="{{ $name }}" value="{{ old($name, $name === 'sender_name' ? ($pickup?->contact_person ?? auth()->user()->name) : ($name === 'sender_mobile' ? ($pickup?->phone ?? auth()->user()->mobile) : '')) }}" @if(in_array($name,['sender_mobile','recipient_mobile'],true)) type="text" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" data-digit-limit="10" @elseif($name==='destination_pincode') type="text" inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" data-digit-limit="6" @elseif(in_array($name,['weight_grams','length_cm','width_cm','height_cm','package_value_rupees'],true)) type="number" min="1" @endif required></label>
@endforeach
@include('shared.weight-inputs')
<label>Shipping mode<select class="field" name="shipping_mode" x-model="mode" @change="selectMode()" required><option value="surface" :disabled="modes && !modes.surface?.available">Surface</option><option value="express" :disabled="!modes?.express?.available">Express / Air</option></select></label>
<input type="hidden" name="commission_override" :value="override ? '1' : '0'" value="{{ old('commission_override', '0') }}">
<label>Add Your Commission (₹)<input class="field" name="agent_commission_rupees" type="number" min="0" step="0.01" inputmode="decimal" x-model="margin" @input="override=true" value="{{ old('agent_commission_rupees', number_format($defaultMarginPaise/100, 2, '.', '')) }}"></label>
<div class="sm:col-span-2 text-sm"><p>Shipping mode: <span x-text="mode === 'express' ? 'Express / Air' : 'Surface'">Surface</span></p><p>Courier Rate (Wallet Deduction): ₹<span x-text="walletDisplay">{{ session()->has('wallet_quote_paise') ? number_format(session('wallet_quote_paise')/100,2) : '—' }}</span></p><p>Agent profit: ₹<span x-text="marginPaise === null ? '—' : (marginPaise / 100).toFixed(2)">{{ number_format($defaultMarginPaise/100,2) }}</span></p><p>Final Customer Price: ₹<span x-text="total">—</span></p><p class="text-xs text-slate-500">The final rate and default percentage are recalculated when you book. Editing the commission overrides this shipment only.</p></div>
<div class="sm:col-span-2"><button class="btn" @disabled($registeredPickups->isEmpty())>Reserve and book</button></div>
</form>
@endsection
