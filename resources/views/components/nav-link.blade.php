@props(['active', 'icon' => null])

@php
// Top bar link with its icon. The active page is underlined in Bayyara orange.
$classes = ($active ?? false)
            ? 'inline-flex items-center gap-2 whitespace-nowrap border-b-[3px] border-citrus px-1 pt-[3px] text-sm font-semibold text-white focus:outline-hidden focus-visible:ring-2 focus-visible:ring-citrus'
            : 'inline-flex items-center gap-2 whitespace-nowrap border-b-[3px] border-transparent px-1 pt-[3px] text-sm font-medium text-sage transition-colors hover:text-white focus:outline-hidden focus-visible:ring-2 focus-visible:ring-citrus';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    @if ($icon)
        <x-icon :name="$icon" class="h-[18px] w-[18px]" />
    @endif
    {{ $slot }}
</a>
