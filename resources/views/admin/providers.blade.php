@extends('layouts.app')
@section('title','Courier APIs')
@section('content')
<h1 class="mb-5">Courier APIs</h1>
@foreach($providers as $provider)
<form method="post" action="{{ route('admin.provider.update',$provider) }}" data-confirm="Save this courier configuration and commission schedule?" class="card mb-5 max-w-4xl space-y-6">
    @csrf @method('PUT')
    <div class="section-line"><h2>{{ $provider->name }}</h2><x-status :value="$provider->connection_status"/></div>
    <div class="grid gap-4 sm:grid-cols-2">
        <label>Client account name<input class="field" name="client_name" value="{{ old('client_name',$provider->client_name) }}" placeholder="Exact name supplied by Delhivery"></label>
        <label>Provider name<input class="field" name="name" value="{{ old('name',$provider->name) }}" required></label>
        <label>Environment<select class="field" name="environment">@foreach(['sandbox'=>'Sandbox','production'=>'Production'] as $key=>$name)<option value="{{ $key }}" @selected(old('environment',$provider->environment)===$key)>{{ $name }}</option>@endforeach</select></label>
        <label>API token<input class="field" name="api_token" type="password" autocomplete="new-password" placeholder="{{ $provider->api_token ? 'Stored token · leave blank to keep' : 'No token stored' }}"></label>
    </div>
    <fieldset><legend>Commission</legend><div class="grid gap-4 sm:grid-cols-3">
        <label>Commission type<select class="field" name="type">@foreach(['fixed'=>'Fixed','percentage'=>'Percentage'] as $key=>$name)<option value="{{ $key }}" @selected(old('type',$provider->commission?->type)===$key)>{{ $name }}</option>@endforeach</select></label>
        <x-amount name="fixed_rupees" label="Fixed commission" :value="$provider->commission?->fixed_paise??0"/>
        <x-amount name="commission_percent" label="Percentage commission" unit="%" max="100" :value="$provider->commission?->percentage_basis_points??0"/>
    </div></fieldset>
    <fieldset><legend>Master wallet</legend><div class="grid gap-4 sm:grid-cols-2">
        <x-amount name="master_wallet_alert_rupees" label="Low balance threshold" :value="$provider->master_wallet_alert_paise"/>
        <x-amount name="recorded_master_wallet_rupees" label="Manually recorded balance" :optional="true" :value="$provider->recorded_master_wallet_paise"/>
    </div><p class="mt-2 text-xs text-slate-500">Manual record only. Last recorded {{ $provider->master_wallet_recorded_at ?? 'never' }}.</p></fieldset>
    <label class="flex items-center gap-2"><input type="checkbox" name="enabled" value="1" @checked(old('name') !== null ? old('enabled') : $provider->enabled)>Provider enabled</label>
    <div class="flex flex-wrap gap-3">
        <button class="btn">Save settings</button>
        @if($provider->code === 'delhivery')
            <button class="btn-muted" type="submit" form="test-provider-{{ $provider->id }}">Test Connection</button>
        @endif
    </div>
</form>
@if($provider->code === 'delhivery')
<form id="test-provider-{{ $provider->id }}" method="post" action="{{ route('admin.provider.test',$provider) }}" class="hidden">@csrf</form>
<p class="mt-2 max-w-4xl text-xs text-slate-500">Test Connection performs read-only authentication, pincode serviceability, and rate checks. It never creates shipments, pickups, or warehouses.</p>
@endif
@endforeach
@endsection
