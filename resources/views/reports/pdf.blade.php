<!doctype html>
<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px}table{width:100%;border-collapse:collapse;margin:12px 0}th,td{border:1px solid #ddd;padding:5px;text-align:left}h1{font-size:18px}h2{font-size:13px}</style></head><body><div style="text-align:center;margin-bottom:12px"><x-logo :document="true" style="width:180px;height:auto" /></div>
<h1>Financial report</h1>
<p>{{ $filters['from'] }} to {{ $filters['to'] }} · Confirmed transactions</p>
<table>@foreach($summary as $label=>$value)<tr><th>{{ str_replace('_',' ',ucfirst($label)) }}</th><td>{{ in_array($label,['bookings','inward','outward']) ? $value : '₹'.number_format($value/100,2) }}</td></tr>@endforeach</table>
@foreach(['bookings'=>'Confirmed bookings','recharges'=>'Completed recharges','disputes'=>'Weight adjustments','inward'=>'Inward parcels','outward'=>'Outward handovers'] as $key=>$heading)
<h2>{{ $heading }}</h2><table><tr><th>Reference / AWB</th>@if($admin)<th>Agent</th><th>Shop</th>@endif<th>Amount / status</th></tr>
@forelse($$key as $row)<tr><td>{{ $row->reference ?? $row->awb }}</td>@if($admin)<td>#{{ $key==='disputes' ? $row->shipment->user?->id : $row->user?->id }} · {{ $key==='disputes' ? $row->shipment->user?->name : $row->user?->name }}</td><td>{{ $key==='disputes' ? $row->shipment->user?->profile?->shop_name : $row->user?->profile?->shop_name }}</td>@endif<td>{{ $key==='bookings' ? $row->quoted_amount_paise : (in_array($key,['recharges','disputes']) ? $row->amount_paise : $row->status) }}</td></tr>@empty<tr><td colspan="4">None</td></tr>@endforelse</table>
@endforeach
</body></html>
