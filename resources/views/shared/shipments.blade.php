@extends('layouts.app')
@section('title','Shipments')
@section('content')
<h1 class="mb-5 text-2xl font-bold">Shipments</h1>
<div class="card overflow-x-auto p-0"><table class="w-full"><thead class="bg-slate-50"><tr>@foreach(['Reference','Agent','Recipient','AWB','Wallet charge','Status','Documents','Created'] as $heading)<th class="th">{{ $heading }}</th>@endforeach</tr></thead><tbody>
@forelse($shipments as $s)<tr class="border-t"><td class="td">{{ $s->reference }}</td><td class="td">{{ $admin?$s->user?->name:auth()->user()->name }}</td><td class="td">{{ $s->recipient_name }}</td><td class="td">{{ $s->tracking_number??'—' }}</td><td class="td">{{ $s->quoted_amount_paise===null?'—':'₹'.number_format($s->quoted_amount_paise/100,2) }}</td><td class="td">{{ str_replace('_',' ',ucfirst($s->status)) }}
@if($admin && $s->status==='needs_reconciliation')<form method="post" action="{{ route('admin.parcels.reconcile',$s) }}" class="mt-2 flex flex-wrap gap-2">@csrf<select class="field" name="outcome"><option value="booked">Confirmed booked</option><option value="failed">Confirmed failed</option></select><input class="field" name="awb" placeholder="AWB if booked"><button class="btn">Resolve</button></form>@endif</td>
<td class="td">@if($s->status==='booked' && $s->tracking_number)<a class="block text-blue-700 underline" href="{{ route($admin?'admin.labels.download':'agent.labels.download',$s) }}">Label PDF</a><a class="block text-blue-700 underline" href="{{ route($admin?'admin.receipts.download':'agent.receipts.download',$s) }}">Thermal receipt</a><a class="block text-blue-700 underline" href="{{ route($admin?'admin.receipts.download':'agent.receipts.download',$s) }}?layout=a4">A4 receipt</a>@if(!$admin)<form class="mt-2 flex gap-1" method="post" action="{{ route('agent.shipments.retail',$s) }}">@csrf @method('PATCH')<input class="field w-24" type="number" min="0" step="0.01" name="retail_rupees" value="{{ $s->retail_charge_paise===null?'':$s->retail_charge_paise/100 }}" placeholder="Retail ₹"><button class="text-blue-700">Save</button></form>@endif @endif</td>
<td class="td">{{ $s->created_at->format('d M Y') }}</td></tr>
@empty<tr><td class="td" colspan="8">No shipments yet.</td></tr>@endforelse
</tbody></table></div><div class="mt-4">{{ $shipments->links() }}</div>
@endsection
