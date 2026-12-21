<link rel="icon" type="image/x-icon" href="{{ asset(config('branding.favicon', 'favicon.ico')) }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
<meta name="theme-color" content="#0f172a">
<meta name="application-name" content="{{ config('branding.name', 'ZUPOMNI') }}">
<meta name="description" content="{{ $metaDescription }}">
<meta name="robots" content="{{ $indexable ? 'index, follow, max-image-preview:large' : 'noindex, nofollow' }}">
@if($indexable)
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:type" content="website">
<meta property="og:locale" content="en_IN">
<meta property="og:site_name" content="{{ $contacts['public_brand'] ?? config('branding.name') }}">
<meta property="og:title" content="{{ $metaTitle }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:image" content="{{ asset('logo.png') }}">
<meta property="og:image:alt" content="{{ config('branding.name') }} — Fast Courier. Every Parcel.">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="{{ $metaTitle }}">
<meta name="twitter:description" content="{{ $metaDescription }}">
<meta name="twitter:image" content="{{ asset('logo.png') }}">
<meta name="twitter:image:alt" content="{{ config('branding.name') }} logo">
@endif
