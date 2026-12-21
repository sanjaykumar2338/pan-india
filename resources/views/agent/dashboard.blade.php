@extends('layouts.app')
@section('title','Overview')
@section('content')
<p class="mb-4"><a class="text-blue-700 underline" href="{{ route('agent.shop-changes') }}">Request pickup shop changes or view change history</a></p>
@php
    $money = fn ($paise) => '₹'.number_format($paise/100,2);
    $metrics = [
        ['Available balance',$money($availablePaise),'wallet','blue'],
        ['Total bookings',$stats['total'],'package','teal'],
        ['Pending pickups',$stats['pickups'],'calendar-clock','amber'],
        ['Total wallet balance',$money($wallet->balance_paise),'banknote','violet'],
    ];
    $actions = [
        ['Book a parcel','agent.book-parcel','package-plus',[]], ['Receive a parcel','agent.inward','log-in',[]],
        ['Request a pickup','agent.pickup-request','truck',[]], ['Manage wallet','agent.wallet','wallet',[]],
    ];
@endphp
@include('shared.dashboard-overview', ['heading'=>'Agent overview','description'=>'Welcome back, '.auth()->user()->name.'.','prefix'=>'agent'])
@if($availablePaise===0)
    <div class="notice notice-warning"><x-icon name="circle-alert"/><p>Your available balance is zero. <a href="{{ route('agent.wallet') }}">Recharge your wallet</a> to book a parcel.</p></div>
@endif
<div class="dashboard-pair">
    <section class="card"><h2>Recent shipments</h2>
        @forelse($shipments as $shipment)
            <div class="activity-row"><div><strong>{{ $shipment->reference }}</strong><small>{{ $shipment->created_at->format('d M, H:i') }}</small></div><x-status :value="$shipment->status"/></div>
        @empty<x-empty-state icon="package-open">Your shipments will appear here after booking.</x-empty-state>@endforelse
    </section>
    <section class="card"><h2>Workspace summary</h2>
        @foreach(['Inward parcels'=>$stats['inward'],'Outward handovers'=>$stats['outward'],'Security reserve'=>$money(min($wallet->balance_paise,$reservePaise)),'Shipment holds'=>$money($wallet->security_hold_paise)] as $label=>$value)
            <div class="summary-row"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
        @endforeach
    </section>
</div>
@include('shared.dashboard-parcels', ['admin'=>false])
@endsection
