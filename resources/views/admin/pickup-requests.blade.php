@extends('layouts.app')
@section('title','Pickup requests')
@section('content')
<h1 class="mb-5 text-2xl font-bold">Pickup requests</h1>
@forelse($requests as $pickup)
<div class="card mb-4"><h2 class="font-semibold">{{ $pickup->user->name }} · {{ $pickup->reference }}</h2><p class="text-sm">{{ $pickup->requested_date }} · {{ $pickup->requested_time }} · <x-status :value="$pickup->status"/> @if($pickup->external_id) · Delhivery {{ $pickup->external_id }} @endif <a class="text-blue-700 underline" href="{{ route('admin.manifests.download',$pickup) }}">Manifest PDF</a></p>
@if($pickup->reconciliation_note)<p class="mt-2 text-sm text-amber-900">{{ $pickup->reconciliation_note }}</p>@endif
@if(in_array($pickup->status,['scheduled','needs_reconciliation']))<form method="post" data-confirm="Apply this confirmed pickup outcome?" action="{{ route('admin.pickup-requests.resolve',$pickup) }}" class="mt-3 flex gap-2">@csrf<select class="field" aria-label="Status" name="status"><option value="completed">Confirmed completed</option><option value="failed">Confirmed failed</option><option value="cancelled">Confirmed cancelled</option></select><button class="btn">Resolve</button></form>@endif</div>
@empty<div class="card"><x-empty-state>No pickup requests yet.</x-empty-state></div>@endforelse
{{ $requests->links() }}
@endsection
