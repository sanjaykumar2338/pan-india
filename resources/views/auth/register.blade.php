@extends('layouts.app')
@section('title','Agent registration')
@section('content')
@php
    $steps = ['Business details','Shop address','KYC documents','Account password'];
    $fields = [['name','shop_name','email','mobile'],['shop_address','city','state','pincode'],['identity_proof','address_proof','shop_photograph'],['password','password_confirmation']];
    $start = 0;
    foreach ($fields as $index => $names) {
        if ($errors->hasAny($names)) {
            // Browsers clear file selections after a server validation redirect.
            $start = min($index, 2);
            break;
        }
    }
@endphp
<div class="auth-heading"><h1>Agent registration</h1><p>Register your shop for access to the courier portal.</p></div>
<form method="post" action="{{ route('register.store') }}" enctype="multipart/form-data" x-data="registration({{ $start }})" @submit="finish($event)" @keydown.enter="enter($event)" @invalid.capture="reveal($event)">
    @csrf
    <div class="step-progress" aria-label="Registration progress">
        @foreach($steps as $name)<span :class="step >= {{ $loop->index }} && 'filled'"></span>@endforeach
    </div>
    @foreach($steps as $index => $heading)
    <section class="form-step" data-step="{{ $index }}" x-show="step === {{ $index }}">
        <small>Step {{ $index+1 }} of 4</small><h2 tabindex="-1">{{ $heading }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @if($index < 2)
                @foreach($fields[$index] as $name)
                    @php $label = ['name'=>'Full name','shop_name'=>'Shop name','email'=>'Email address','mobile'=>'Mobile number','shop_address'=>'Street address','city'=>'City','state'=>'State','pincode'=>'Pincode'][$name]; @endphp
                    <label class="{{ $name === 'shop_address' ? 'sm:col-span-2' : '' }}"><span class="label">{{ $label }}</span>
                        @if($name === 'shop_address')<textarea class="field" name="{{ $name }}" rows="2" maxlength="2000" required>{{ old($name) }}</textarea>
                        @else<input class="field" name="{{ $name }}" value="{{ old($name) }}" type="{{ $name === 'email' ? 'email' : ($name === 'mobile' ? 'tel' : 'text') }}"
                            @if($name === 'mobile') inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="Enter a 10-digit mobile number"
                            @elseif($name === 'pincode') inputmode="numeric" maxlength="6" pattern="[1-9][0-9]{5}" title="Enter a six-digit Indian pincode" @endif required>@endif
                    </label>
                @endforeach
            @elseif($index === 2)
                <p class="sm:col-span-2 text-sm text-slate-500">Upload clear copies, up to 5 MB per file.</p>
                @foreach(['identity_proof'=>'Identity proof','address_proof'=>'Address proof','shop_photograph'=>'Shop photograph'] as $name=>$label)
                    <div class="upload-box sm:col-span-2" x-data="filePreview">
                        <label for="{{ $name }}" class="label"><x-icon name="upload"/>{{ $label }}</label>
                        <input id="{{ $name }}" type="file" name="{{ $name }}" accept="image/jpeg,image/png{{ $name!=='shop_photograph'?',application/pdf':'' }}" @change="select($event)" required>
                        <template x-if="url && image"><img :src="url" alt="Selected file preview"></template>
                        <template x-if="url && !image"><a :href="url" target="_blank" rel="noopener" class="action-link">Preview selected PDF <x-icon name="arrow-up-right"/></a></template>
                    </div>
                @endforeach
            @else
                <p class="sm:col-span-2 text-sm text-slate-500">Use at least 12 characters. Your application will be reviewed before access is enabled.</p>
                <div class="sm:col-span-2"><x-password :new="true"/></div>
                <div class="sm:col-span-2"><x-password name="password_confirmation" label="Confirm password" :new="true"/></div>
            @endif
        </div>
    </section>
    @endforeach
    <div class="step-actions">
        <button type="button" class="btn-muted" x-show="step > 0" @click="go(step-1)">Back</button>
        <button type="button" class="btn ml-auto" x-show="step < 3" @click="next()">Continue <x-icon name="arrow-right"/></button>
        <button class="btn ml-auto" x-show="step === 3">Submit registration <x-icon name="arrow-right"/></button>
    </div>
</form>
<p class="auth-footer">Already registered? <a class="action-link" href="{{ route('login') }}">Sign in</a></p>
@endsection
