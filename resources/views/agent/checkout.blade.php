@extends('layouts.app')
@section('title','Complete recharge')
@section('content')
<div class="card max-w-lg"><h1 class="text-xl font-semibold">Recharge ₹{{ number_format($payment->amount_paise/100,2) }}</h1><p class="mt-2 text-sm text-slate-500">Reference: {{ $payment->reference }}</p><button id="pay" class="btn mt-5">Pay with Razorpay</button><p class="mt-3 text-sm text-slate-500">Wallet credit appears only after payment capture is verified.</p></div>
<form id="confirmation" method="post" action="{{ route('agent.wallet.callback') }}">@csrf<input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.getElementById('pay').addEventListener('click', function () {
 const form=document.getElementById('confirmation');
 new Razorpay({key:@json($keyId),amount:@json($payment->amount_paise),currency:'INR',order_id:@json($payment->order_id),name:@json(config('app.name')),handler:function(response){for(const key of ['razorpay_order_id','razorpay_payment_id','razorpay_signature']) form.elements[key].value=response[key];form.submit();}}).open();
});
</script>
@endsection
