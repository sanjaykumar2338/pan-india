<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
    <section class="card min-w-0">
        <div class="mb-5 flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
            <div><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Ticket #{{ $ticket->id }}</p><h1 class="mt-1 text-2xl font-bold">{{ $ticket->subject }}</h1></div>
            <x-status :value="$ticket->status"/>
        </div>
        <div class="space-y-4">
            @forelse($ticket->messages as $message)
                @php($fromAdmin = $message->user?->isAdmin())
                <div class="flex {{ $fromAdmin ? 'justify-end' : 'justify-start' }}">
                    <article class="max-w-[88%] rounded-2xl px-4 py-3 {{ $fromAdmin ? 'rounded-br-sm bg-blue-600 text-white' : 'rounded-bl-sm bg-slate-100 text-slate-800' }}">
                        <div class="flex items-center justify-between gap-4 text-xs {{ $fromAdmin ? 'text-blue-100' : 'text-slate-500' }}"><strong>{{ $message->user?->name ?? ($fromAdmin ? 'Admin' : 'Agent') }}</strong><time datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->format('d M Y, H:i') }}</time></div>
                        <p class="mt-2 whitespace-pre-wrap text-sm leading-relaxed">{{ $message->body }}</p>
                    </article>
                </div>
            @empty
                <div class="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">No conversation messages are available.</div>
            @endforelse
        </div>
        <form class="mt-6 border-t border-slate-100 pt-5" method="post" action="{{ route($replyRoute,$ticket) }}">
            @csrf
            <label>Reply<textarea class="field mt-2" name="message" rows="4" placeholder="Write a reply..." required>{{ old('message') }}</textarea></label>
            <div class="mt-3 flex justify-end"><button class="btn"><x-icon name="arrow-right"/>Send Reply</button></div>
        </form>
    </section>
    <aside class="card h-fit">
        <h2 class="text-base">Ticket information</h2>
        <dl class="mt-4 space-y-3 text-sm">
            <div><dt class="text-slate-500">Agent</dt><dd class="font-semibold">{{ $ticket->user?->name ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Category</dt><dd class="font-semibold">{{ ucfirst($ticket->category) }}</dd></div>
            <div><dt class="text-slate-500">AWB</dt><dd class="font-semibold">{{ $ticket->awb ?: '—' }}</dd></div>
            <div><dt class="text-slate-500">Last updated</dt><dd class="font-semibold">{{ $ticket->updated_at?->format('d M Y, H:i') }}</dd></div>
        </dl>
        @if($admin)
            <form class="mt-6 border-t border-slate-100 pt-5" method="post" action="{{ route('admin.support.update',$ticket) }}">
                @csrf @method('PATCH')
                <label>Status<select class="field mt-2" name="status"><option value="open" @selected($ticket->status === 'open')>Open</option><option value="in_progress" @selected($ticket->status === 'in_progress')>In Progress</option><option value="resolved" @selected($ticket->status === 'resolved')>Resolved</option></select></label>
                <button class="btn-muted mt-3 w-full">Update Status</button>
            </form>
        @endif
    </aside>
</div>
