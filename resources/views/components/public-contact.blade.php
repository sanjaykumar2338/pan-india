@props(['contacts'])
<a href="mailto:{{ $contacts['public_email'] }}">{{ $contacts['public_email'] }}</a>
@if(!empty($contacts['public_phone']))
<a href="tel:{{ $contacts['public_phone'] }}">Call {{ preg_replace('/^\+91(\d{10})$/', '+91 $1', $contacts['public_phone']) }}</a>
@endif
@if(!empty($contacts['public_whatsapp']))
<a href="https://wa.me/{{ $contacts['public_whatsapp'] }}">WhatsApp {{ preg_replace('/^91(\d{10})$/', '+91 $1', $contacts['public_whatsapp']) }}</a>
@endif
<address>{{ $contacts['public_address'] }}</address>
