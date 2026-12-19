@extends('public.layout')
@section('content')
<article class="public-wrap policy-content"><p class="eyebrow">LEGAL & POLICIES</p><h1>{{ $title }}</h1><p class="draft-notice">Draft — pending client approval. This content is under review.</p><div class="whitespace-pre-line">{{ $content }}</div><p><a href="mailto:support@zupomni.com">Questions? Contact support@zupomni.com</a></p></article>
@endsection
