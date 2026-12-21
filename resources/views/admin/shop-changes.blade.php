@extends('layouts.app')
@section('title', 'Shop change approvals')
@section('content')
<h1 class="mb-4 text-2xl font-bold">Shop change approvals</h1>
<p class="mb-5">Review previous and proposed pickup details. Approval updates the existing Delhivery warehouse only. Registered details are preserved until synchronization is confirmed.</p>
@forelse($changes as $change)
<section class="card mb-5">
    <h2 class="font-semibold">Request #{{ $change->id }} · {{ $change->location->display_name }} · {{ $change->requester->name }}</h2>
    <p class="mt-2 text-sm">Existing warehouse: {{ $change->warehouse_name }}</p>
    @include('shared.shop-change-details', ['showReviewer' => true])
    @if($change->status === 'pending')
    <form method="post" action="{{ route('admin.shop-changes.review', $change) }}" class="mt-4 grid gap-3">
        @csrf
        <label>Review note (required for rejection)<textarea class="field" name="note" maxlength="500"></textarea></label>
        <div class="flex flex-wrap gap-3"><button class="btn" name="decision" value="approve">Approve and synchronize</button><button class="btn" name="decision" value="reject">Reject request</button></div>
    </form>
    @elseif($change->status === 'needs_reconciliation' || ($change->status === 'syncing' && $change->sync_started_at?->lte(now()->subMinutes(2))))
    <div class="mt-4 rounded border border-amber-200 bg-amber-50 p-4">
        <h3 class="font-semibold">Manual reconciliation</h3>
        <p class="mt-2 text-sm">Verify the same warehouse in Delhivery One or with your Delhivery account contact. Confirm every proposed detail before applying it locally. If the update is unsupported, arrange it with Delhivery manually. Do not create a replacement warehouse. Return-address changes are not confirmed by this API; verify them separately with Delhivery where needed.</p>
        <form method="post" action="{{ route('admin.shop-changes.reconcile', $change) }}" class="mt-3 grid gap-3">
            @csrf
            <label>Verified outcome<select class="field" name="outcome"><option value="updated">All proposed details confirmed on the existing warehouse</option><option value="unchanged">Previous details confirmed / restored; close without changes</option></select></label>
            <label>Type the exact existing warehouse name<input class="field" name="warehouse_name" required maxlength="255"></label>
            <label>Verification reference / note (no credentials)<textarea class="field" name="note" required maxlength="500"></textarea></label>
            <label><input type="checkbox" name="verified" value="1" required> I verified all address, phone and pincode details on the existing warehouse.</label>
            <button class="btn">Record reconciliation</button>
        </form>
    </div>
    @elseif(in_array($change->status, ['queued', 'syncing']))
        <p class="mt-3 text-sm">Waiting for synchronization. Refresh for the result. If a worker is interrupted, manual reconciliation becomes available two minutes after synchronization starts.</p>
    @endif
</section>
@empty<div class="card">No shop change requests.</div>@endforelse
{{ $changes->links() }}
@endsection
