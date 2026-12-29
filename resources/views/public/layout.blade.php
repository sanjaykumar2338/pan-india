<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    @php
        $metaTitle = trim($__env->yieldContent('title', $title ?? 'Fast Courier. Every Parcel.')).' | '.$contacts['public_brand'];
        $metaDescription = trim($__env->yieldContent('description', 'ZUPOMNI prepaid courier booking through local partner shops. Track your parcel and become an agent.'));
        $indexable = request()->routeIs('home') || (request()->routeIs('public.policy') && ($final ?? false));
    @endphp
    <title>{{ $metaTitle }}</title>
    @include('shared.site-meta')
    @if(request()->routeIs('home'))
        @php
            $businessSchema = [
                '@context' => 'https://schema.org',
                '@type' => 'LocalBusiness',
                'name' => config('branding.name'),
                'url' => route('home'),
                'logo' => asset(config('branding.logo')),
                'slogan' => 'Fast Courier. Every Parcel.',
                'email' => $contacts['public_email'],
            ];
            if (!empty($contacts['public_phone'])) $businessSchema['telephone'] = $contacts['public_phone'];
            if (!empty($contacts['public_address'])) $businessSchema['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $contacts['public_address'], 'addressCountry' => 'IN'];
        @endphp
        <script type="application/ld+json">{!! json_encode($businessSchema, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @endif
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="public-site">
<a class="sr-only focus:not-sr-only" href="#main">Skip to content</a>
<header x-data="{open:false}" @keydown.escape.window="open=false"><div class="public-wrap public-nav"><a class="public-logo" href="{{ route('home') }}" aria-label="ZUPOMNI home"><img src="{{ asset('logo.webp') }}" width="170" height="64" alt="ZUPOMNI courier and parcel delivery logo"></a><button class="mobile-nav-button" @click="open=!open" :aria-expanded="open" aria-controls="public-navigation">Menu ☰</button><nav id="public-navigation" :class="{'is-open':open}" @click="open=false"><a href="{{ route('home') }}#track">Track Parcel</a><a href="{{ route('home') }}#services">Services</a><a href="{{ route('home') }}#agent">Become an Agent</a><a class="public-outline" href="{{ route('login') }}">Agent Login</a><a class="public-button" href="{{ route('register') }}">Register as an Agent</a></nav></div></header>
<main id="main">@yield('content')</main>
<footer><div class="public-wrap footer-grid"><div><strong>{{ $contacts['public_brand'] }}</strong><p>Fast Courier. Every Parcel.</p><p>Connecting local shops to a nationwide courier network.</p></div><div><strong>Quick links</strong><a href="{{ route('home') }}#track">Track Shipment</a><a href="{{ route('register') }}">Become an Agent</a><a href="{{ route('login') }}">Agent Login</a>@if(request()->routeIs('home'))<a href="{{ route('admin.login') }}">Super Admin Login</a>@endif</div><div><strong>Legal & policies</strong>@foreach(\App\Http\Controllers\PublicController::POLICIES as $slug => $label)<a href="{{ route('public.policy',$slug) }}">{{ $label }}</a>@endforeach</div><div><strong>Customer support</strong><x-public-contact :contacts="$contacts" /></div></div><div class="public-wrap copyright">© {{ date('Y') }} {{ $contacts['public_brand'] }}. All rights reserved.</div></footer>
@if(!empty($contacts['public_whatsapp']))
<a class="whatsapp-support" href="https://wa.me/{{ $contacts['public_whatsapp'] }}" aria-label="Contact {{ $contacts['public_brand'] }} support on WhatsApp"><x-icon name="messages-square" /><span>WhatsApp support</span></a>
@endif
</body></html>
