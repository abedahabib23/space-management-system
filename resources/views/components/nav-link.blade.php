@props(['active'])

@php
// Top bar link. The active page is marked with a strip of floor tape along the bottom edge.
$classes = ($active ?? false)
            ? 'inline-flex items-center whitespace-nowrap border-b-[3px] border-tape px-1 pt-[3px] text-sm font-semibold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-tape'
            : 'inline-flex items-center whitespace-nowrap border-b-[3px] border-transparent px-1 pt-[3px] text-sm font-medium text-sage transition-colors hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-tape';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
