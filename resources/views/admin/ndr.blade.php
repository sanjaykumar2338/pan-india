@extends('layouts.app')
@section('title',$title)
@section('content')
@php
    $statusColumn = $type === 'ndr' ? 'ndr_status' : 'rto_status';
    $statusOptions = $type === 'ndr'
        ? ['open' => 'Open', 'reattempt_requested' => 'Re-attempt requested', 'resolved' => 'Resolved']
        : ['initiated' => 'Initiated', 'in_transit' => 'In transit', 'returned' => 'Returned', 'resolved' => 'Resolved'];
    $syncRoute = ($admin ? 'admin.' : 'agent.').$type.'.sync';
@endphp

<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
        <p class="mt-1 text-sm text-slate-500">Shipments appear here after a supported Delhivery failure status is synced, or when an admin records the case manually.</p>
    </div>
    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Courier mutations disabled</span>
</div>

<form class="card mb-5 flex flex-wrap items-end gap-3" method="get">
    <label class="filter-control">AWB search<input class="field" name="awb" value="{{ request('awb') }}" placeholder="Enter AWB"></label>
    @if($admin)
        <label class="filter-control">Agent<select class="field" name="agent_id"><option value="">All agents</option>@foreach($agents as $agent)<option value="{{ $agent->id }}" @selected((string) request('agent_id') === (string) $agent->id)>{{ $agent->name }}</option>@endforeach</select></label>
    @endif
    <label class="filter-control">Status<select class="field" name="status"><option value="">All statuses</option>@foreach($statusOptions as $value => $label)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>@endforeach</select></label>
    <button class="btn">Apply filters</button>
    @if(request()->hasAny(['awb','agent_id','status']))<a class="btn-muted" href="{{ url()->current() }}">Clear</a>@endif
</form>

<div class="card overflow-x-auto p-0">
    <table class="w-full">
        <thead><tr>@foreach(['AWB','Agent','Shipment status','Failure reason','Latest tracking','Remarks','Action'] as $heading)<th class="th">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($shipments as $shipment)
            <tr class="border-t align-top">
                <td class="td font-semibold">{{ $shipment->tracking_number ?: 'Not assigned' }}</td>
                <td class="td">{{ $shipment->user?->name ?? '—' }}<br><span class="text-xs text-slate-500">{{ $shipment->user?->profile?->shop_name }}</span></td>
                <td class="td"><x-status :value="$shipment->status"/><br><span class="text-xs">{{ strtoupper($type) }}: {{ $shipment->{$statusColumn} ?? '—' }}</span></td>
                <td class="td">{{ $shipment->failure_reason ?? '—' }}</td>
                <td class="td">{{ $shipment->latest_tracking_status ?? '—' }}</td>
                <td class="td">{{ $shipment->delivery_remarks ?? '—' }}</td>
                <td class="td">
                    @if($shipment->tracking_number)
                        <form method="post" action="{{ route($syncRoute,$shipment) }}">@csrf<button class="btn-muted text-sm">Refresh tracking</button></form>
                    @endif
                    @if($type === 'ndr' && $shipment->ndr_status === 'open' && ! $shipment->reattempt_requested_at)
                        <form class="mt-2" method="post" action="{{ route($admin ? 'admin.ndr.reattempt' : 'agent.ndr.reattempt',$shipment) }}">@csrf<button class="btn-muted text-sm">Request re-attempt</button></form>
                    @elseif($shipment->reattempt_reference)
                        <span class="mt-2 block text-xs text-slate-500">Ref: {{ $shipment->reattempt_reference }}</span>
                    @endif
                    <details class="mt-2 min-w-56">
                        <summary class="cursor-pointer text-sm font-semibold text-blue-700">View details &amp; history</summary>
                        <div class="mt-2 space-y-1 text-xs text-slate-600">
                            <p><strong>Reference:</strong> {{ $shipment->reference }}</p>
                            <p><strong>Recipient:</strong> {{ $shipment->recipient_name }} · {{ $shipment->destination_pincode }}</p>
                            <p><strong>Failure reason:</strong> {{ $shipment->failure_reason ?? 'Not recorded' }}</p>
                            <p><strong>Remarks:</strong> {{ $shipment->delivery_remarks ?? 'None' }}</p>
                            <p class="pt-1 font-semibold text-slate-700">Tracking history</p>
                            @forelse($shipment->events as $event)
                                <p>{{ $event->occurred_at?->format('d M Y H:i') }} · {{ $event->status }} · {{ $event->description ?: 'No remarks' }}</p>
                            @empty
                                <p>No tracking events recorded yet.</p>
                            @endforelse
                        </div>
                    </details>
                </td>
            </tr>
        @empty
            <tr><td class="td" colspan="7"><x-empty-state icon="inbox">No {{ strtolower($title) }} shipments match these filters. Shipments appear after Delhivery tracking is refreshed with a supported failure status or an admin records an NDR/RTO case.</x-empty-state></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $shipments->links() }}</div>
@endsection
