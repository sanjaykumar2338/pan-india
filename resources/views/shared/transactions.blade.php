@extends('layouts.app') @section('title',request()->routeIs('admin.wallets')?'Wallets':'Transactions') @section('content')
<h1 class="mb-5 text-2xl font-bold">{{ request()->routeIs('admin.wallets')?'Agent wallets':'Wallet transactions' }}</h1>
@if($admin)
<form class="card mb-5 flex flex-wrap gap-3" method="get"><label class="filter-control"><span>Agent</span><select class="field" aria-label="Filter by agent" name="agent_id"><option value="">All agents</option>@foreach($agents as $agent)<option value="{{ $agent->id }}" @selected(($filters['agent_id']??'')==$agent->id)>{{ $agent->name }}</option>@endforeach</select></label><label class="filter-control"><span>From date</span><input class="field" type="date" aria-label="From date" name="from" value="{{ $filters['from']??'' }}"></label><label class="filter-control"><span>To date</span><input class="field" type="date" aria-label="To date" name="to" value="{{ $filters['to']??'' }}"></label><button class="btn">Filter</button></form>
<div class="card mb-5"><h2 class="font-semibold">Agent wallet balances</h2>@foreach($wallets as $wallet)<p class="border-t py-2 text-sm">{{ $wallet->user->name }} · Total ₹{{ number_format($wallet->balance_paise/100,2) }} · Held ₹{{ number_format((min($wallet->balance_paise,app(\App\Services\Wallet\WalletService::class)->reservePaise())+$wallet->security_hold_paise)/100,2) }} · Available ₹{{ number_format(app(\App\Services\Wallet\WalletService::class)->available($wallet)/100,2) }}</p>@endforeach{{ $wallets->links() }}</div>
@endif
@include('shared.wallet-ledger')
@endsection
