@extends('layouts.app')
@section('title','Forgot password')
@section('content')
<div class="auth-heading"><span class="auth-icon"><x-icon name="mail"/></span><h1>Forgot password?</h1><p>Enter your registered email to receive a password reset link.</p></div>
<form class="form-stack" method="post" action="{{ route('password.email') }}">@csrf
    <div><label for="email" class="label">Email address</label><input id="email" class="field" type="email" name="email" autocomplete="email" value="{{ old('email') }}" required autofocus></div>
    <button class="btn w-full">Send reset link <x-icon name="arrow-right"/></button>
</form>
<p class="auth-footer"><a class="action-link" href="{{ route($adminAccess ? 'admin.login' : 'login') }}">Back to sign in</a></p>
@endsection
