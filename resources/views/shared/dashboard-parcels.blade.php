<div class="dashboard-pair">
    <section class="card"><h2>Recent inward parcels</h2>
        @forelse($recentInward as $parcel)
            <div class="activity-row"><div><strong>{{ $parcel->awb }}</strong><small>{{ $admin ? $parcel->user->name : $parcel->receiver_name }}</small></div><x-status :value="$parcel->status"/></div>
        @empty<x-empty-state icon="package-open">Received parcels will appear here.</x-empty-state>@endforelse
    </section>
    <section class="card"><h2>Recent handovers</h2>
        @forelse($recentHandovers as $handover)
            <div class="activity-row"><div><strong>{{ $handover->awb }}</strong><small>{{ $handover->handed_at->format('d M Y, H:i') }}</small></div><x-status :value="$handover->status"/></div>
        @empty<x-empty-state icon="truck">Courier handovers will appear here.</x-empty-state>@endforelse
    </section>
</div>
