<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:{{ $layout==='thermal'?'5mm':'18mm' }};}body{font-family:DejaVu Sans,sans-serif;color:#111;font-size:{{ $layout==='thermal'?'11px':'14px' }};}.receipt{max-width:{{ $layout==='thermal'?'90mm':'170mm' }};margin:auto}.title{text-align:center;font-size:18px;font-weight:bold}.row{border-bottom:1px dashed #999;padding:7px 0}.price{text-align:right;font-size:17px;font-weight:bold}</style></head><body><div class="receipt">
<div class="title">BOOKING RECEIPT</div><p style="text-align:center">{{ $shipment->user->profile?->shop_name }}<br>{{ $shipment->user->profile?->shop_address }}<br>{{ $shipment->user->profile?->city }}, {{ $shipment->user->profile?->state }} {{ $shipment->user->profile?->pincode }}</p>
<div class="row">Booking ID: {{ $shipment->reference }}<br>AWB: {{ $shipment->tracking_number }}<br>Date: {{ $shipment->created_at->format('d M Y H:i') }}</div>
<div class="row">Sender: {{ $shipment->sender_name }} · {{ $shipment->sender_mobile }}<br>Receiver: {{ $shipment->recipient_name }} · {{ $shipment->recipient_mobile }}<br>Destination PIN: {{ $shipment->destination_pincode }}</div>
<div class="row">Weight: {{ $shipment->weight_grams }} g<br>Courier: Delhivery One</div>
<div class="price">Retail charge ₹{{ number_format($retailPaise/100,2) }}</div><p style="text-align:center">Thank you</p>
</div></body></html>
