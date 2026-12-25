@extends('layouts.app')
@section('title','Pincode & rate calculator')
@section('content')
<h1 class="mb-5 text-2xl font-bold">Pincode & rate calculator</h1>
<form class="card grid gap-4 sm:grid-cols-2" method="post">@csrf
@include('shared.pickup-select', ['choices' => $availablePickups, 'selectedId' => old('pickup_location_id', $input['pickup_location_id'] ?? null), 'manualOrigin' => true])
<label>Origin pincode<input class="field" name="origin" inputmode="numeric" maxlength="6" value="{{ old('origin', $input['origin'] ?? '') }}" required></label>
<label>Destination pincode<input class="field" name="destination" inputmode="numeric" maxlength="6" value="{{ old('destination', $input['destination'] ?? '') }}" required></label>
@include('shared.weight-inputs')
<input type="hidden" name="payment_mode" value="Pre-paid">
<button class="btn sm:col-span-2">Calculate</button>
</form>
@if($error)<div class="notice notice-error mt-4">{{ $error }}</div>@endif
@if($quote)
<div class="card mt-4"><h2 class="mb-3 font-semibold">Calculation result</h2>
<p>Actual: {{ $quote['weights']['actual_weight_grams'] }} gm · Volumetric: {{ $quote['weights']['volumetric_weight_grams'] }} gm · Chargeable: {{ $quote['weights']['chargeable_weight_grams'] }} gm</p>
@if(!$quote['serviceable'])<p>Pincodes are not serviceable for prepaid shipping.</p>@else
<div class="mt-3 grid gap-3 sm:grid-cols-2">@foreach(['surface'=>'Surface','express'=>'Express / Air'] as $code=>$label)
<div class="rounded-lg border p-3"><h3 class="font-semibold">{{ $label }}</h3>
@if($quote['modes'][$code])
<p>Courier charge: ₹{{ number_format($quote['modes'][$code]['quote']['base_paise']/100,2) }}</p>
<p>Admin commission: ₹{{ number_format($quote['modes'][$code]['quote']['margin_paise']/100,2) }}</p>
<p>Final shipping price: ₹{{ number_format($quote['modes'][$code]['quote']['total_paise']/100,2) }}</p>
@if($quote['modes'][$code]['estimated_delivery_days'])<p>Estimated delivery: {{ $quote['modes'][$code]['estimated_delivery_days'] }} days</p>@endif
@else<p>Unavailable</p>@endif
</div>@endforeach</div>@endif</div>
@endif
@endsection
