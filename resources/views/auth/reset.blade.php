@extends('layouts.app')
@section('title','Set new password')
@section('content')
<div class="auth-heading"><span class="auth-icon"><x-icon name="lock-keyhole"/></span><h1>Set a new password</h1><p>Choose a password with at least 12 characters.</p></div>
<form class="form-stack" method="post" action="{{ route('password.update') }}">@csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div><label for="email" class="label">Email address</label><input id="email" class="field" type="email" name="email" autocomplete="username" value="{{ old('email',request('email')) }}" required></div>
    <x-password label="New password" :new="true"/><x-password name="password_confirmation" label="Confirm password" :new="true"/>
    <button class="btn w-full">Update password <x-icon name="arrow-right"/></button>
</form>
<p class="auth-footer"><a class="action-link" href="{{ route('login') }}">Back to sign in</a></p>
@endsection
