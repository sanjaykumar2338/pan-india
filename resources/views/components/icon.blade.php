@props(['name'])
<svg {{ $attributes->class('icon') }} aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
    <use href="{{ asset('ui/icons.svg') }}#{{ $name }}"></use>
</svg>
