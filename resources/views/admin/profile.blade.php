@extends('layouts.app')
@section('title','Manage profile')
@section('content')
<div class="mb-5">
    <h1 class="text-2xl font-bold">Manage profile</h1>
    <p class="mt-1 text-slate-600">Update your Super Admin account details and password.</p>
</div>
<div class="dashboard-pair items-start">
    <section class="card">
        <h2 class="mb-2 text-lg font-semibold">Account details</h2>
        <p class="mb-5 text-sm text-slate-600">Your email address is used to sign in. Password reset links are sent to {{ config('auth.super_admin_reset_email') }}.</p>
        <form method="post" action="{{ route('admin.profile.update') }}" class="grid gap-4">
            @csrf @method('PATCH')
            <div><label class="label" for="name">Full name</label><input class="field" id="name" name="name" value="{{ old('name', $admin->name) }}" autocomplete="name" maxlength="100" required></div>
            <div><label class="label" for="email">Email address</label><input class="field" id="email" type="email" name="email" value="{{ old('email', $admin->email) }}" autocomplete="email" maxlength="255" required></div>
            <div><label class="label" for="mobile">Mobile number</label><input class="field" id="mobile" type="tel" name="mobile" value="{{ old('mobile', $admin->mobile) }}" autocomplete="tel" maxlength="20"></div>
            <x-password name="current_password" id="details_current_password" label="Current password"/>
            <button class="btn">Save account details</button>
        </form>
    </section>
    <section class="card">
        <h2 class="mb-2 text-lg font-semibold">Change password</h2>
        <p class="mb-5 text-sm text-slate-600">Use a new password with at least 16 characters.</p>
        <form method="post" action="{{ route('admin.profile.password') }}" class="grid gap-4">
            @csrf @method('PATCH')
            <x-password name="current_password" id="password_current_password" label="Current password"/>
            <x-password name="password" label="New password" :new="true" :minlength="16"/>
            <x-password name="password_confirmation" label="Confirm new password" :new="true" :minlength="16"/>
            <button class="btn">Update password</button>
        </form>
    </section>
</div>
@endsection
