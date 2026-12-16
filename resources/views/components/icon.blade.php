@props(['name'])
@php
    // Keep the newer navigation icons self-contained as a fallback for browsers
    // that retain an older cached version of the external SVG sprite.
    $inlineIcons = ['calculator', 'messages-square', 'triangle-alert', 'rotate-ccw'];
@endphp
<svg {{ $attributes->class('icon') }} aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
    @if(in_array($name, $inlineIcons, true))
        @switch($name)
            @case('calculator')
                <rect width="16" height="20" x="4" y="2" rx="2"/>
                <path d="M8 6h8M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01M16 18h.01"/>
                @break
            @case('messages-square')
                <path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/>
                <path d="M8 9h8M8 13h5"/>
                @break
            @case('triangle-alert')
                <path d="m21.73 18-8-14a2 2 0 0 0-3.46 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/>
                <path d="M12 9v4M12 17h.01"/>
                @break
            @case('rotate-ccw')
                <path d="M3 12a9 9 0 1 0 3-6.7L3 8"/>
                <path d="M3 3v5h5"/>
                @break
        @endswitch
    @else
        <use href="{{ asset('ui/icons.svg') }}#{{ $name }}"></use>
    @endif
</svg>
