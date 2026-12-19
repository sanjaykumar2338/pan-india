@extends('public.layout')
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
