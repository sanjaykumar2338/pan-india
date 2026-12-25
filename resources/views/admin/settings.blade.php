@extends('layouts.app')
@section('title','Business settings')
@section('content')
<h1 class="mb-5">Business settings</h1>
<form method="post" action="{{ route('admin.settings.update') }}" class="card max-w-2xl space-y-5">
    @csrf @method('PUT')
    <label class="block">Application name<input class="field" name="app_name" value="{{ old('app_name',$settings['app_name']??'Courier Portal') }}" required></label>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-amount name="minimum_recharge_rupees" label="Minimum wallet recharge" min="500" :value="$settings['minimum_recharge_paise']??50000"/>
        <x-amount name="security_hold_rupees" label="Agent security hold" min="300" :value="max(30000, $settings['security_hold_paise']??30000)"/>
    </div>
    <p class="text-sm text-slate-500">{{ $settings['currency']??'INR' }} · {{ $settings['timezone']??'Asia/Kolkata' }}</p>
    <h2>Public website</h2>
    <p>Leave numbers empty to hide them. WhatsApp requires country code and digits only. Policy content supports plain text or safe HTML (headings, paragraphs and lists). Mark content final only after client approval.</p>
    @foreach(['public_brand' => 'Public brand name', 'public_email' => 'Support email', 'public_address' => 'Office address', 'public_phone' => 'Support phone', 'public_whatsapp' => 'WhatsApp number'] as $key => $label)
    <label class="block">{{ $label }}<input class="field" name="{{ $key }}" value="{{ old($key,$settings[$key]??'') }}"></label>
    @endforeach
    @foreach(\App\Http\Controllers\PublicController::POLICIES as $key => $label)
    <label class="block">{{ $label }}<textarea class="field" name="{{ $key }}" rows="6">{{ old($key,$settings[$key]??\App\Http\Controllers\PublicController::draft($key)) }}</textarea></label>
    <div class="grid gap-4 sm:grid-cols-2">
        <label>Content format<select class="field" name="{{ $key }}_format">@foreach(['text' => 'Plain text', 'html' => 'HTML'] as $value => $text)<option value="{{ $value }}" @selected(old($key.'_format',$settings[$key.'_format']??'text')===$value)>{{ $text }}</option>@endforeach</select></label>
        <label>Approval status<select class="field" name="{{ $key }}_status">@foreach(['draft' => 'Draft — pending approval', 'final' => 'Final — client approved'] as $value => $text)<option value="{{ $value }}" @selected(old($key.'_status',$settings[$key.'_status']??'draft')===$value)>{{ $text }}</option>@endforeach</select></label>
    </div>
    @endforeach
    <button class="btn">Save settings</button>
</form>
@endsection
