@extends('layouts.app')
@section('title','Book parcel')
@section('content')
<h1 class="mb-4 text-2xl font-bold">Book a Delhivery parcel</h1>
<p class="mb-4 text-sm text-slate-600">Pickup shop: {{ $pickup?->display_name }} &middot; Registration: {{ $pickup?->registration_label ?? 'Pending' }} &middot; Available wallet &#8377;{{ number_format($availablePaise/100,2) }}</p>
@if($pickup?->last_error)<p class="notice notice-error mb-4">{{ $pickup->last_error }}</p>@endif
@if(!$provider?->enabled || !$provider?->api_token || !$provider?->client_name || $registeredPickups->isEmpty() || !app(\App\Services\Courier\CourierManager::class)->provider('delhivery')->supportsLiveBooking())
<div class="card mb-4 text-sm text-amber-900">Booking requires a registered warehouse and enabled courier configuration. You can still check rates without warehouse registration or wallet funds.</div>
@endif
<form class="card mb-5 grid gap-4 sm:grid-cols-2" method="post" action="{{ route('agent.book-parcel.quote') }}">
@csrf
<h2 class="sm:col-span-2 font-semibold">Check serviceability and estimated charge</h2>
@include('shared.pickup-select', ['choices' => $availablePickups, 'selectedId' => old('pickup_location_id', $pickup?->id), 'manualOrigin' => false])
<label>Destination pincode<input class="field" name="destination_pincode" inputmode="numeric" maxlength="6" value="{{ old('destination_pincode') }}" required></label>
<label>Weight (grams)<input class="field" type="number" min="1" name="weight_grams" value="{{ old('weight_grams') }}" required></label>
@foreach(['length_cm'=>'Length','width_cm'=>'Width','height_cm'=>'Height'] as $name=>$label)<label>{{ $label }} (cm)<input class="field" type="number" min="1" name="{{ $name }}" value="{{ old($name) }}" required></label>@endforeach
<div class="sm:col-span-2"><button class="btn">Calculate</button></div>
<p class="sm:col-span-2 text-xs text-slate-500">Delhivery's rate API uses weight and pincodes. Dimensions are captured for manifestation; the estimate may differ from final courier charges.</p>
</form>
@if(session('quote'))@php $q=session('quote'); @endphp<div class="card mb-5">Base courier estimate &#8377;{{ number_format($q['base_paise']/100,2) }} + Admin commission &#8377;{{ number_format($q['margin_paise']/100,2) }} = Final wallet charge &#8377;{{ number_format($q['total_paise']/100,2) }}</div>@endif
<form class="card grid gap-4 sm:grid-cols-2" method="post" data-confirm="Reserve wallet funds and submit this parcel for booking?" action="{{ route('agent.book-parcel.store') }}">
@csrf<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key',$key) }}">
<h2 class="sm:col-span-2 font-semibold">Parcel details</h2>
@include('shared.pickup-select', ['choices' => $registeredPickups, 'selectedId' => old('pickup_location_id', $registeredPickups->first()?->id), 'manualOrigin' => false])
@foreach(['sender_name'=>'Sender name','sender_mobile'=>'Sender mobile','recipient_name'=>'Receiver name','recipient_mobile'=>'Receiver mobile','destination_address'=>'Receiver address','destination_pincode'=>'Destination pincode','weight_grams'=>'Weight (grams)','length_cm'=>'Length (cm)','width_cm'=>'Width (cm)','height_cm'=>'Height (cm)','product_description'=>'Product description','package_value_rupees'=>'Parcel value (INR)','seller_gst_tin'=>'Seller GSTIN','hsn_code'=>'HSN code','invoice_reference'=>'Invoice reference'] as $name=>$label)
<label class="{{ $name==='destination_address'?'sm:col-span-2':'' }}">{{ $label }}<input class="field" name="{{ $name }}" value="{{ old($name, $name === 'sender_name' ? ($pickup?->contact_person ?? auth()->user()->name) : ($name === 'sender_mobile' ? ($pickup?->phone ?? auth()->user()->mobile) : '')) }}" @if(in_array($name,['weight_grams','length_cm','width_cm','height_cm','package_value_rupees'])) type="number" min="1" @endif required></label>
@endforeach
<div class="sm:col-span-2"><button class="btn" @disabled($registeredPickups->isEmpty())>Reserve and book</button></div>
</form>
@endsection
