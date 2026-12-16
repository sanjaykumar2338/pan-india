@extends('layouts.app')
@section('title','Support Tickets')
@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-2xl font-bold">Support Tickets</h1><p class="mt-1 text-sm text-slate-500">Review agent conversations and manage ticket status.</p></div>
</div>
<div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach([['Total','total','slate'],['Open','open','amber'],['In Progress','in_progress','blue'],['Resolved','resolved','green']] as [$label,$key,$tone])
        <div class="card p-4"><p class="text-sm text-slate-500">{{ $label }}</p><strong class="mt-1 block text-2xl">{{ $summary[$key] }}</strong></div>
    @endforeach
</div>
<form class="card mb-5 flex flex-wrap items-end gap-3" method="get">
    <label class="filter-control">Search<input class="field" name="search" value="{{ request('search') }}" placeholder="Ticket, subject or AWB"></label>
    <label class="filter-control">Category<select class="field" name="category"><option value="">All categories</option>@foreach(['shipment','payment','account','other'] as $category)<option value="{{ $category }}" @selected(request('category') === $category)>{{ ucfirst($category) }}</option>@endforeach</select></label>
    <label class="filter-control">Status<select class="field" name="status"><option value="">All statuses</option><option value="open" @selected(request('status') === 'open')>Open</option><option value="in_progress" @selected(request('status') === 'in_progress')>In Progress</option><option value="resolved" @selected(request('status') === 'resolved')>Resolved</option></select></label>
    <button class="btn">Apply filters</button>
    @if(request()->hasAny(['search','category','status']))<a class="btn-muted" href="{{ route('admin.support') }}">Clear</a>@endif
</form>
<div class="card overflow-x-auto p-0">
    <table class="w-full">
        <thead><tr>@foreach(['Ticket ID','Subject','Agent','Category','AWB','Status','Last updated',''] as $heading)<th class="th">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($tickets as $ticket)
            <tr>
                <td class="td font-semibold">#{{ $ticket->id }}</td>
                <td class="td max-w-xs"><span class="block truncate">{{ $ticket->subject }}</span></td>
                <td class="td">{{ $ticket->user?->name ?? '—' }}</td>
                <td class="td">{{ ucfirst($ticket->category) }}</td>
                <td class="td">{{ $ticket->awb ?: '—' }}</td>
                <td class="td"><x-status :value="$ticket->status"/></td>
                <td class="td">{{ $ticket->updated_at?->format('d M Y, H:i') }}</td>
                <td class="td"><a class="action-link" href="{{ route('admin.support.show',$ticket) }}">View <x-icon name="arrow-right"/></a></td>
            </tr>
        @empty
            <tr><td class="td" colspan="8"><x-empty-state icon="messages-square">No support tickets match your filters.</x-empty-state></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $tickets->links() }}</div>
@endsection
