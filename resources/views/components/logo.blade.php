@props(['document' => false])
<img {{ $attributes->merge(['style' => 'max-width:100%;height:auto;object-fit:contain']) }} src="{{ $document ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path(config('branding.document_logo')))) : asset(config('branding.logo')) }}" alt="{{ config('branding.name') }}" width="1408" height="768" />
