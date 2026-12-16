@extends('layouts.app')
@section('title','Support Tickets')
@section('content')
<div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-2xl font-bold">Support Tickets</h1><p class="mt-1 text-sm text-slate-500">Track your requests and continue the conversation with support.</p></div>
    <a class="btn" href="#create-ticket"><x-icon name="plus"/>Create Ticket</a>
</div>
<div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
    @foreach([['Total','total'],['Open','open'],['In Progress','in_progress'],['Resolved','resolved']] as [$label,$key])
        <div class="card p-4"><p class="text-sm text-slate-500">{{ $label }}</p><strong class="mt-1 block text-2xl">{{ $summary[$key] }}</strong></div>
    @endforeach
</div>
<form id="create-ticket" class="card mb-5 grid gap-4 sm:grid-cols-2" method="post" action="{{ route('agent.support.store') }}">
    @csrf
    <h2 class="sm:col-span-2">Create a support ticket</h2>
    <label>Subject<input class="field" name="subject" value="{{ old('subject') }}" required></label>
    <label>Category<select class="field" name="category"><option value="shipment">Shipment</option><option value="payment">Payment</option><option value="account">Account</option><option value="other">Other</option></select></label>
    <label>AWB reference <span class="font-normal text-slate-400">(optional)</span><input class="field" name="awb" value="{{ old('awb') }}"></label>
    <label class="sm:col-span-2">Message<textarea class="field" name="message" rows="4" required>{{ old('message') }}</textarea></label>
    <button class="btn sm:col-span-2">Submit Ticket</button>
</form>
<div class="card overflow-x-auto p-0">
    <table class="w-full">
        <thead><tr>@foreach(['Ticket ID','Subject','Category','AWB','Status','Last updated',''] as $heading)<th class="th">{{ $heading }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($tickets as $ticket)
            <tr>
                <td class="td font-semibold">#{{ $ticket->id }}</td>
                <td class="td max-w-xs"><span class="block truncate">{{ $ticket->subject }}</span></td>
                <td class="td">{{ ucfirst($ticket->category) }}</td>
                <td class="td">{{ $ticket->awb ?: '—' }}</td>
                <td class="td"><x-status :value="$ticket->status"/></td>
                <td class="td">{{ $ticket->updated_at?->format('d M Y, H:i') }}</td>
                <td class="td"><a class="action-link" href="{{ route('agent.support.show',$ticket) }}">View <x-icon name="arrow-right"/></a></td>
            </tr>
        @empty
            <tr><td class="td" colspan="7"><x-empty-state icon="messages-square">You have not created any support tickets yet.</x-empty-state></td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $tickets->links() }}</div>
@endsection
