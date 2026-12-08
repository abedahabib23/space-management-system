@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full border-s-4 border-tape py-2 pe-4 ps-3 text-start text-base font-semibold text-white focus:outline-none focus-visible:bg-pine-soft'
            : 'block w-full border-s-4 border-transparent py-2 pe-4 ps-3 text-start text-base font-medium text-sage transition-colors hover:bg-pine-soft hover:text-white focus:outline-none focus-visible:bg-pine-soft focus-visible:text-white';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
