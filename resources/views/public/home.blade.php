@extends('public.layout')
@section('title', 'Prepaid Courier and Parcel Tracking in India')
@section('description', 'Send prepaid parcels through ZUPOMNI partner shops and track shipments by AWB. Delivery availability and rates depend on courier serviceability.')
@section('content')
<section class="public-hero" id="track"><div class="route-art" aria-hidden="true"><svg viewBox="0 0 1000 400" preserveAspectRatio="none"><path d="M0 300L180 120 360 300 620 60 850 280 1000 100M0 80L260 360 500 120 780 360 1000 200" fill="none" stroke="white" stroke-width="2" stroke-dasharray="10 12"/><circle cx="180" cy="120" r="12" fill="#FACC15"/><circle cx="850" cy="280" r="12" fill="#FACC15"/></svg></div><div class="public-wrap hero-content"><p class="eyebrow">YOUR LOCAL SHOP. YOUR NATIONWIDE COURIER.</p><h1>Fast, Reliable <span>Courier Delivery</span><br> Across 19,000+ Pincodes in India</h1><p>Send parcels with confidence. Prepaid booking through local partner shops,<br class="desktop-break"> with tracking that keeps you connected every step of the way.</p><form class="tracking-form" method="post" action="{{ route('public.track') }}">@csrf<label class="sr-only" for="awb">AWB / tracking number</label><input id="awb" name="awb" value="{{ $awb ?? old('awb') }}" placeholder="Enter AWB / Tracking Number" required minlength="6" maxlength="40" pattern="[A-Za-z0-9-]+" autocomplete="off"><button class="public-button">Track Shipment →</button></form><p class="tracking-hint">Your parcel’s journey, one tracking number away.</p>
@if($errors->any())<div class="tracking-result" role="alert">{{ $errors->first() }}</div>@endif
@if(!empty($trackingError))<div class="tracking-result" role="alert">{{ $trackingError }}</div>@endif
</div></section>
@if(!empty($result))
<section class="tracking-result-section" aria-label="Tracking result">
<div class="public-wrap">
<div class="tracking-result tracking-panel" role="status" aria-live="polite">
    <p class="tracking-panel-title">Tracking status · AWB #{{ $awb }}</p>
    <div class="tracking-summary">
        <div class="tracking-summary-awb"><span>AWB</span><strong>{{ $awb }}</strong></div>
        <div class="tracking-summary-facts">
            @if($result['location'])<p><span>Latest scan location</span><strong>{{ $result['location'] }}</strong></p>@endif
            @if($result['route'])<p><span>Route</span><strong>{{ $result['route'] }}</strong></p>@endif
            @if($result['eta'])<p><span>Expected delivery</span><strong>{{ $result['eta'] }}</strong></p>@endif
            @if($result['updated'])<p><span>Latest update</span><strong>{{ $result['updated'] }}</strong></p>@endif
        </div>
        <strong class="tracking-summary-status">{{ $result['status'] }}</strong>
    </div>
    <ol class="tracking-progress" aria-label="Shipment progress">
        @foreach($result['stages'] as $stage)
        <li class="tracking-progress-step tracking-progress-step--{{ $stage['state'] }}">
            <span class="tracking-progress-marker" aria-hidden="true">{{ $stage['state'] === 'completed' ? '✓' : '' }}</span>
            <h3>{{ $stage['label'] }}</h3>
            <span class="tracking-progress-state">{{ ucfirst($stage['state']) }}</span>
            <p>{{ $stage['note'] }}@if($stage['time']) · {{ $stage['time'] }}@endif</p>
        </li>
        @endforeach
    </ol>
    <div class="tracking-scans">
        <h3>Live shipment updates</h3>
        <ol>@forelse(array_reverse($result['events']) as $event)
            <li><time>{{ $event['time'] ?? 'Time unavailable' }}</time><span class="tracking-scan-dot" aria-hidden="true"></span><div><strong>{{ $event['status'] }}</strong>@if($event['location'])<span>{{ $event['location'] }}</span>@endif</div></li>
            @empty<li class="tracking-scan-empty">Courier scan updates are not available yet.</li>
        @endforelse</ol>
    </div>
    <div class="tracking-support"><span>Need help with this parcel?</span><div>
        @if(!empty($contacts['public_phone']))<a href="tel:{{ $contacts['public_phone'] }}">Call support</a>@endif
        @if(!empty($contacts['public_whatsapp']))<a href="https://wa.me/{{ $contacts['public_whatsapp'] }}">WhatsApp support</a>@endif
        <a href="mailto:{{ $contacts['public_email'] }}">Email support</a>
    </div></div>
</div>
</div>
</section>
@endif
<section class="public-wrap services-section" id="services"><p class="eyebrow">DELIVERING MORE POSSIBILITIES</p><h2>Why choose ZUPOMNI?</h2><p>Simple prepaid courier solutions for people, shops and growing businesses.</p><div class="services-grid">
@foreach([['truck','PAN-India Reach','Reach 19,000+ pincodes across India through our courier partner network. Serviceability depends on the destination.'],['wallet','Easy Prepaid Booking','Visit an authorized local partner shop for simple prepaid booking and shipping labels.'],['map-pin','Live Tracking & Support','Follow your shipment’s progress online and connect with our support team when you need help.']] as [$icon,$heading,$copy])
<article><span class="service-icon"><x-icon :name="$icon"/></span><h3>{{ $heading }}</h3><p>{{ $copy }}</p></article>@endforeach
</div></section>
<section class="public-wrap agent-section" id="agent"><div class="agent-card"><div><p class="eyebrow">GROW WITH ZUPOMNI</p><h2>Turn your shop into a<br>ZUPOMNI Courier Center</h2><p>Built for <strong>Mobile Shops, Xerox Centers, Cyber Cafes and Stationery Stores.</strong> Add courier booking to the services your neighbourhood already trusts.</p><div class="agent-badges"><span>Zero franchise fee</span><span>Simple KYC: Aadhaar, PAN & photograph</span></div><a class="public-button" href="{{ route('register') }}">Register as an Agent →</a></div><ol class="onboarding">@foreach(['Register' => 'Submit your shop details and KYC documents.', 'Get approved' => 'Our team reviews your application before activation.', 'Recharge your wallet' => 'Add funds to your approved agent account.', 'Start booking' => 'Book prepaid parcels, print labels and arrange handover.'] as $heading => $copy)<li><span>{{ $loop->iteration }}</span><div><h3>{{ $heading }}</h3><p>{{ $copy }}</p></div></li>@endforeach</ol></div></section>
@endsection
