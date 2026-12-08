@extends('layouts.app')
@section('title','Wallet')
@section('content')
<h1 class="mb-5 text-2xl font-bold">Wallet</h1>
<div class="grid gap-4 sm:grid-cols-3">@foreach(['Total balance'=>$wallet->balance_paise,'Held balance'=>min($wallet->balance_paise,$reservePaise)+$wallet->security_hold_paise,'Available balance'=>$availablePaise] as $label=>$paise)<div class="card"><p class="text-sm text-slate-500">{{ $label }}</p><p class="mt-2 text-2xl font-bold">₹{{ number_format($paise/100,2) }}</p></div>@endforeach</div>
@if($availablePaise===0)<p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Insufficient available balance for bookings. The first ₹{{ number_format($reservePaise/100,2) }} is reserved as a security hold.</p>@endif
<div class="card mt-5 max-w-xl"><h2 class="font-semibold">Recharge wallet</h2>@if($paymentEnabled)<form class="mt-4 flex gap-3" method="post" action="{{ route('agent.wallet.recharge') }}">@csrf<label class="flex-1">Amount (₹)<input class="field" type="number" name="amount_rupees" min="{{ ceil($minimumPaise/100) }}" max="1000000" step="1" required></label><button class="btn self-end">Recharge</button></form>@else<p class="mt-2 text-sm text-slate-500">Razorpay recharge will be available when payment credentials are configured.</p>@endif<p class="mt-2 text-xs text-slate-500">Minimum recharge ₹{{ number_format($minimumPaise/100,2) }}.</p></div>
<div class="card mt-5"><h2 class="font-semibold">Payment status</h2>@forelse($payments as $payment)<p class="border-t py-2 text-sm">{{ $payment->reference }} · ₹{{ number_format($payment->amount_paise/100,2) }} · {{ ucfirst($payment->status) }}</p>@empty<p class="mt-2 text-sm text-slate-500">No recharges yet.</p>@endforelse</div>
<div class="mt-5"><h2 class="mb-3 font-semibold">Transaction history</h2>@include('shared.wallet-ledger')</div>
@endsection
