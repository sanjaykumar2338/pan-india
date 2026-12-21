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
@endsection
