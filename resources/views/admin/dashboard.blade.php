@extends('layouts.app')
@section('title','Overview')
@section('content')
@if($stats['shop_changes'] > 0)
<div class="notice notice-warning" role="status"><p><strong>{{ $stats['shop_changes'] }} shop change request(s) need review or synchronization.</strong> <a class="text-blue-700 underline" href="{{ route('admin.shop-changes') }}">Review shop changes</a></p></div>
@endif
@php
    $money = fn ($paise) => '₹'.number_format($paise/100,2);
    $metrics = [
        ['Total parcels', $stats['total_parcels'], 'package','blue'],
        ['Active agents', $stats['active_agents'], 'users-round','teal'],
        ['Pending approvals', $stats['pending_agents'], 'badge-check','amber'],
        ['Wallet balances', $money($wallet_total_paise), 'wallet','violet'],
    ];
    $actions = [
        ['Review pending KYC','admin.agents','badge-check',['status'=>'pending']],
        ['View parcel register','admin.parcels','boxes',[]],
        ['Manage pickup requests','admin.pickup-requests','calendar-clock',[]],
        ['View transactions','admin.transactions','arrow-left-right',[]],
    ];
@endphp
@include('shared.dashboard-overview', ['heading'=>'Operations overview','description'=>'Shipment activity, agent approvals and finances across your network.','prefix'=>'admin'])
@foreach($providers as $provider)
    @if($provider->code==='delhivery' && $provider->recorded_master_wallet_paise!==null && $provider->recorded_master_wallet_paise < $provider->master_wallet_alert_paise)
        <div class="notice notice-warning"><x-icon name="circle-alert"/><p>Delhivery master wallet balance of {{ $money($provider->recorded_master_wallet_paise) }} is below the {{ $money($provider->master_wallet_alert_paise) }} threshold. Last recorded {{ $provider->master_wallet_recorded_at }}. Verify the balance in Delhivery One.</p></div>
    @endif
@endforeach
<div class="dashboard-pair">
    <section class="card"><h2>Network summary</h2>
        @foreach(['Total agents'=>$stats['total_agents'],"Today's bookings"=>$stats['today_bookings'],'Inward parcels'=>$stats['inward_parcels'],'Outward handovers'=>$stats['outward_handovers']] as $label=>$value)
            <div class="summary-row"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></div>
        @endforeach
    </section>
    <section class="card"><h2>Financial summary</h2>
        @foreach(['Completed recharges'=>$stats['wallet_collections_paise'],'Booking revenue'=>$stats['revenue_paise'],'Commission earned'=>$stats['commission_paise']] as $label=>$value)
            <div class="summary-row"><span>{{ $label }}</span><strong>{{ $money($value) }}</strong></div>
        @endforeach
    </section>
</div>
<div class="dashboard-pair">
    <section class="card"><h2>Recent transactions</h2>
        @forelse($recent as $transaction)
            <div class="activity-row"><div><strong>{{ ucfirst(str_replace('_',' ',$transaction->type)) }}</strong><small>{{ $transaction->created_at->format('d M, H:i') }}</small></div><strong>{{ $money($transaction->amount_paise) }}</strong></div>
        @empty<x-empty-state icon="wallet">Wallet transactions will appear here.</x-empty-state>@endforelse
    </section>
    <section class="card"><h2>Courier API status</h2>
        @forelse($providers as $provider)
            <div class="activity-row"><strong>{{ $provider->name }}</strong><x-status :value="$provider->connection_status"/></div>
        @empty<x-empty-state icon="cable">No courier connection configured.</x-empty-state>@endforelse
    </section>
</div>
@include('shared.dashboard-parcels', ['admin'=>true])
@endsection
