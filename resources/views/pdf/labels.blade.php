<!doctype html><html><head><meta charset="utf-8"><style>
@page { margin: {{ $layout==='thermal' ? '4mm' : '6mm' }}; }
body { font-family: DejaVu Sans, sans-serif; color:#111; font-size:{{ $layout==='a4_4'?'8px':'10px' }}; margin:0; }
.sheet { page-break-after:always; }.sheet:last-child { page-break-after:auto; }
table.grid { width:100%; border-collapse:separate; border-spacing:2mm; table-layout:fixed; }
td.slot { width:50%; vertical-align:top; }
.label { border:1px solid #111; padding:3mm; box-sizing:border-box; height:{{ $layout==='thermal'?'141mm':($layout==='a4_4'?'133mm':'154mm') }}; overflow:hidden; }
.title { font-size:15px; font-weight:bold; border-bottom:2px solid #111; padding-bottom:2mm; }
.row { border-bottom:1px solid #aaa; padding:2mm 0; }
.awb { font-size:15px; font-weight:bold; text-align:center; letter-spacing:1px; margin:2mm 0; }
.barcode { width:100%; max-height:19mm; display:block; }
.small { font-size:8px; } .strong { font-weight:bold; }
</style></head><body>
@php $perPage=$layout==='thermal'?1:($layout==='a4_2'?2:4); @endphp
@foreach(array_chunk($labels,$perPage) as $page)
<div class="sheet"><table class="grid">
@foreach(array_chunk($page,$layout==='thermal'?1:2) as $row)
<tr>@foreach($row as $label)@php $s=$label['shipment']; $shop=$s->user->profile; @endphp
<td class="slot"><div class="label"><div class="title">DELHIVERY · PRE-PAID</div>
<div class="row"><span class="strong">To:</span> {{ $s->recipient_name }}<br>{{ $s->destination_address }}<br>PIN {{ $s->destination_pincode }} · {{ $s->recipient_mobile }}</div>
<div class="row"><span class="strong">From:</span> {{ $shop?->shop_name ?? $s->sender_name }}<br>{{ $shop?->shop_address }}<br>{{ $shop?->city }}, {{ $shop?->state }} {{ $shop?->pincode }} · {{ $s->sender_mobile }}</div>
<div class="awb">{{ $s->tracking_number }}</div><img class="barcode" src="{{ $label['barcode'] }}" alt="Code 128 {{ $s->tracking_number }}">
<div class="row small">Order {{ $s->reference }} · {{ $s->weight_grams }} g · 1 piece @if(!empty($label['slip']['sort_code'])) · Sort {{ $label['slip']['sort_code'] }} @endif</div>
<div class="row small">{{ $s->product_description }} · Booked {{ $s->created_at->format('d M Y') }}</div>
</div></td>@endforeach @if(count($row)===1 && $layout!=='thermal')<td class="slot"></td>@endif</tr>
@endforeach
</table></div>
@endforeach
</body></html>
