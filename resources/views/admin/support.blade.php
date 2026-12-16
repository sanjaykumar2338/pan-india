@extends('layouts.app')
@section('title','Support Tickets')
@section('content')
<h1 class="mb-5 text-2xl font-bold">Support Tickets</h1>
@forelse($tickets as $ticket)
<form class="card mb-4 grid gap-3" method="post" action="{{ route('admin.support.update',$ticket) }}">
    @csrf @method('PATCH')
    <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="font-semibold">#{{ $ticket->id }} · {{ $ticket->subject }}</h2><p class="text-sm text-slate-600">Agent #{{ $ticket->user->id }} · {{ $ticket->user->name }} · {{ ucfirst($ticket->category) }}{{ $ticket->awb ? ' · AWB '.$ticket->awb : '' }}</p></div><x-status :value="$ticket->status"/></div>
    <div class="rounded border bg-slate-50 p-3"><h3 class="text-sm font-semibold">Agent message</h3><p class="mt-1 whitespace-pre-wrap text-sm">{{ $ticket->message }}</p></div>
    @if($ticket->admin_reply)<div class="rounded border border-blue-100 bg-blue-50 p-3"><h3 class="text-sm font-semibold">Admin reply{{ $ticket->repliedBy ? ' · '.$ticket->repliedBy->name : '' }}</h3><p class="mt-1 whitespace-pre-wrap text-sm">{{ $ticket->admin_reply }}</p></div>@endif
    <label>Reply<textarea class="field" name="admin_reply" rows="3" placeholder="Write a reply to the agent">{{ $ticket->admin_reply }}</textarea></label>
    <div class="flex flex-wrap items-end gap-3"><label>Status<select class="field" name="status"><option value="open" @selected($ticket->status==='open')>Open</option><option value="in_progress" @selected($ticket->status==='in_progress')>In Progress</option><option value="resolved" @selected($ticket->status==='resolved')>Resolved</option></select></label><button class="btn">Save reply and status</button></div>
</form>
@empty<div class="card">No support tickets.</div>@endforelse
{{ $tickets->links() }}
@endsection
