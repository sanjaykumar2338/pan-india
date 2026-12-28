@extends('public.layout')
@section('description', 'ZUPOMNI: Fast, Reliable Courier Delivery Across 19,000+ Pincodes in India. Book prepaid parcels through local partner shops and track your shipment online.')
@section('content')
<section class="public-hero" id="track"><div class="route-art" aria-hidden="true"><svg viewBox="0 0 1000 400" preserveAspectRatio="none"><path d="M0 300L180 120 360 300 620 60 850 280 1000 100M0 80L260 360 500 120 780 360 1000 200" fill="none" stroke="white" stroke-width="2" stroke-dasharray="10 12"/><circle cx="180" cy="120" r="12" fill="#FACC15"/><circle cx="850" cy="280" r="12" fill="#FACC15"/></svg></div><div class="public-wrap hero-content"><p class="eyebrow">YOUR LOCAL SHOP. YOUR NATIONWIDE COURIER.</p><h1>Fast, Reliable <span>Courier Delivery</span><br> Across 19,000+ Pincodes in India</h1><p>Send parcels with confidence. Prepaid booking through local partner shops,<br class="desktop-break"> with tracking that keeps you connected every step of the way.</p><form class="tracking-form" method="post" action="{{ route('public.track') }}">@csrf<label class="sr-only" for="awb">AWB / tracking number</label><input id="awb" name="awb" value="{{ $awb ?? old('awb') }}" placeholder="Enter AWB / Tracking Number" required minlength="6" maxlength="40" pattern="[A-Za-z0-9-]+" autocomplete="off"><button class="public-button">Track Shipment →</button></form><p class="tracking-hint">Your parcel’s journey, one tracking number away.</p>
@if($errors->any())<div class="tracking-result" role="alert">{{ $errors->first() }}</div>@endif
@if(!empty($trackingError))<div class="tracking-result" role="alert">{{ $trackingError }}</div>@endif
@if(!empty($result))
<div class="tracking-result tracking-panel" role="status" aria-live="polite">
    <div class="tracking-panel-heading">
        <div><span class="tracking-kicker">Shipment tracking</span><h2>{{ $result['status'] }}</h2><p>AWB {{ $awb }}</p></div>
        <div class="tracking-latest">Latest update<br><strong>{{ $result['updated'] ?? 'Awaiting courier timestamp' }}</strong></div>
    </div>
    <ol class="tracking-steps" aria-label="Shipment progress">
        @foreach($result['stages'] as $stage)
        <li class="tracking-step tracking-step--{{ $stage['state'] }}">
            <span class="tracking-marker" aria-hidden="true">{{ $stage['state'] === 'completed' ? '✓' : '' }}</span>
            <div class="tracking-step-copy"><h3>{{ $stage['label'] }}</h3><p>{{ $stage['note'] }}@if($stage['time']) · {{ $stage['time'] }}@endif</p></div>
            <span class="tracking-state">{{ ucfirst($stage['state']) }}</span>
        </li>
        @endforeach
    </ol>
    <details class="tracking-updates" open>
        <summary>Scan updates <span>{{ count($result['events']) }}</span></summary>
        <ol>
            @forelse(array_reverse($result['events']) as $event)
            <li><strong>{{ $event['status'] }}</strong><span>{{ $event['time'] ?? 'Time unavailable' }}@if($event['location']) · {{ $event['location'] }}@endif</span></li>
            @empty<li>Courier scan updates are not available yet.</li>
            @endforelse
        </ol>
    </details>
</div>
@endif
</div></section>
<section class="public-wrap services-section" id="services"><p class="eyebrow">DELIVERING MORE POSSIBILITIES</p><h2>Why choose ZUPOMNI?</h2><p>Simple prepaid courier solutions for people, shops and growing businesses.</p><div class="services-grid">
@foreach([['truck','PAN-India Reach','Reach 19,000+ pincodes across India through our courier partner network. Serviceability depends on the destination.'],['wallet','Easy Prepaid Booking','Visit an authorized local partner shop for simple prepaid booking and shipping labels.'],['map-pin','Live Tracking & Support','Follow your shipment’s progress online and connect with our support team when you need help.']] as [$icon,$heading,$copy])
<article><span class="service-icon"><x-icon :name="$icon"/></span><h3>{{ $heading }}</h3><p>{{ $copy }}</p></article>@endforeach
</div></section>
<section class="public-wrap agent-section" id="agent"><div class="agent-card"><div><p class="eyebrow">GROW WITH ZUPOMNI</p><h2>Turn your shop into a<br>ZUPOMNI Courier Center</h2><p>Built for <strong>Mobile Shops, Xerox Centers, Cyber Cafes and Stationery Stores.</strong> Add courier booking to the services your neighbourhood already trusts.</p><div class="agent-badges"><span>Zero franchise fee</span><span>Simple KYC: Aadhaar, PAN & photograph</span></div><a class="public-button" href="{{ route('register') }}">Register as an Agent →</a></div><ol class="onboarding">@foreach(['Register' => 'Submit your shop details and KYC documents.', 'Get approved' => 'Our team reviews your application before activation.', 'Recharge your wallet' => 'Add funds to your approved agent account.', 'Start booking' => 'Book prepaid parcels, print labels and arrange handover.'] as $heading => $copy)<li><span>{{ $loop->iteration }}</span><div><h3>{{ $heading }}</h3><p>{{ $copy }}</p></div></li>@endforeach</ol></div></section>
@endsection
