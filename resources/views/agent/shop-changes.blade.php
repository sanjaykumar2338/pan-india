@extends('layouts.app')
@section('title', 'Shop changes')
@section('content')
<h1 class="mb-4 text-2xl font-bold">Shop changes</h1>
<p class="mb-5">Request changes to your pickup address, shop phone or pincode. Current registered details stay in use until Super Admin approves and Delhivery synchronization is confirmed. Your account mobile number is separate.</p>
@forelse($locations as $location)
<section class="card mb-5">
    <h2 class="font-semibold">{{ $location->display_name }}</h2>
    <p class="mt-2 text-sm">Current pickup: {{ $location->address }} · {{ $location->pincode }} · {{ $location->phone }}</p>
    @if($location->openChange)
        <p class="mt-3">Change request #{{ $location->openChange->id }} is {{ str_replace('_', ' ', $location->openChange->status) }}. Another request can be submitted after this one is resolved.</p>
    @elseif($location->status === 'registered' && $location->external_id)
        <form method="post" action="{{ route('agent.shop-changes.store', $location) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            <label class="sm:col-span-2">Proposed address<textarea class="field" name="address" maxlength="500" required>{{ old('address', $location->address) }}</textarea></label>
            <label>Proposed shop phone<input class="field" name="phone" inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" value="{{ old('phone', $location->phone) }}" required></label>
            <label>Proposed pincode<input class="field" name="pincode" inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" value="{{ old('pincode', $location->pincode) }}" required></label>
            <button class="btn sm:col-span-2">Submit changes for approval</button>
        </form>
    @else
        <p class="mt-3">Ask Super Admin to correct, complete or reconcile this shop registration before requesting changes.</p>
    @endif
</section>
@empty<div class="card mb-5">No pickup shops are available. Contact Super Admin to complete registration.</div>@endforelse
<h2 class="mb-3 text-xl font-semibold">Change history</h2>
@forelse($changes as $change)
<section class="card mb-4"><h3 class="font-semibold">Request #{{ $change->id }} · {{ $change->location->display_name }}</h3>@include('shared.shop-change-details')</section>
@empty<p>No changes requested yet.</p>@endforelse
{{ $changes->links() }}
@endsection
