@extends('layouts.app')
@section('title','Sign in')
@section('content')
<div class="auth-heading"><span class="auth-icon"><x-icon name="log-in"/></span><h1>{{ $adminAccess ? 'Super Admin & Staff sign in' : 'Agent sign in' }}</h1><p>Sign in to your courier workspace.</p></div>
<form class="form-stack" method="post" action="{{ route($adminAccess ? 'admin.login.store' : 'login.store') }}">
    @csrf
    <div><label for="email" class="label">Email address</label><input id="email" class="field" type="email" name="email" autocomplete="username" value="{{ old('email') }}" placeholder="you@company.com" required autofocus></div>
    <x-password/>
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm"><label class="flex items-center gap-2"><input type="checkbox" name="remember">Remember me</label><a class="action-link" href="{{ route('password.request', $adminAccess ? ['admin' => 1] : []) }}">Forgot password?</a></div>
    <button class="btn w-full">Sign in <x-icon name="arrow-right"/></button>
</form>
@unless($adminAccess)
<p class="auth-footer">New to the portal? <a class="action-link" href="{{ route('register') }}">Register as an agent</a></p>
@endunless
@endsection
