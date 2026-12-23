@extends('layouts.app')
@section('title','My profile')
@section('content')
<p class="mb-4"><a class="btn" href="{{ route('agent.shop-changes') }}">Request pickup shop changes</a></p>
<h1 class="mb-5">My profile</h1>
<div class="dashboard-pair">
    <section class="card"><div class="section-line mb-4"><h2>Contact details</h2><x-status :value="$agent->status"/></div>
        <dl>@foreach(['Full name'=>$agent->name,'Email address'=>$agent->email,'Mobile number'=>$agent->mobile] as $label=>$value)
            <div class="summary-row"><dt>{{ $label }}</dt><dd class="font-semibold">{{ $value }}</dd></div>
        @endforeach</dl>
    </section>
    <section class="card"><h2>Shop details</h2>
        <dl>@foreach(['Shop name'=>$agent->profile?->shop_name,'Address'=>$agent->profile?->shop_address,'City'=>$agent->profile?->city,'State'=>$agent->profile?->state,'Pincode'=>$agent->profile?->pincode] as $label=>$value)
            <div class="summary-row"><dt>{{ $label }}</dt><dd class="font-semibold">{{ $value ?? '—' }}</dd></div>
        @endforeach</dl>
    </section>
</div>
<section class="card mt-5 max-w-xl" x-data="{type: @js(old('default_commission_type', $agent->profile?->default_commission_type ?? 'fixed'))}">
    <h2 class="mb-2 font-semibold">Default Commission</h2>
    <p class="mb-4 text-sm text-slate-600">Applied to new bookings unless you change the commission for that shipment. Percentage uses the Courier Rate (Wallet Deduction).</p>
    <form method="post" action="{{ route('agent.profile.commission') }}" class="grid gap-3">
        @csrf @method('PATCH')
        <label>Commission type<select class="field" name="default_commission_type" x-model="type"><option value="fixed">Fixed (₹)</option><option value="percentage">Percentage (%)</option></select></label>
        <label><span x-text="type === 'fixed' ? 'Default commission (₹)' : 'Default commission (%)'">Default commission</span><input class="field" name="default_commission_value" type="number" min="0" :max="type === 'percentage' ? '100' : '9999999.99'" step="0.01" value="{{ old('default_commission_value', number_format(($agent->profile?->default_commission_type === 'percentage' ? $agent->profile->default_commission_basis_points : $agent->profile?->default_commission_fixed_paise ?? 0)/100, 2, '.', '')) }}" required></label>
        @error('default_commission_type')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
        @error('default_commission_value')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
        <button class="btn">Save default commission</button>
    </form>
</section>
@endsection
