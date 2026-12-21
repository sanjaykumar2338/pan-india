@extends('public.layout')
@section('description', match (request()->route('policy')) {
    'privacy-policy' => 'Read the ZUPOMNI Privacy Policy covering personal information, courier services, agent verification and privacy requests.',
    'terms-and-conditions' => 'Read the ZUPOMNI Terms & Conditions for courier bookings, agent services, shipment responsibilities and use of the platform.',
    default => 'Read the ZUPOMNI Refund & Cancellation Policy for parcel bookings, cancellation requests and eligible refunds.',
})
@section('content')
<article class="public-wrap policy-content">
    @unless($final)<p class="draft-notice">Draft — pending client approval. This content is under review.</p>@endunless
    @if($html)
        <div class="policy-document">{!! $content !!}</div>
    @else
        <h1>{{ $title }}</h1>
        <div class="whitespace-pre-line">{{ $content }}</div>
    @endif
</article>
@endsection
