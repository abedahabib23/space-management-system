@props(['active', 'icon' => null])

@php
$classes = ($active ?? false)
            ? 'flex w-full items-center gap-3 border-s-4 border-citrus py-2.5 pe-4 ps-3 text-start text-base font-semibold text-white focus:outline-hidden focus-visible:bg-pine-soft'
            : 'flex w-full items-center gap-3 border-s-4 border-transparent py-2.5 pe-4 ps-3 text-start text-base font-medium text-sage transition-colors hover:bg-pine-soft hover:text-white focus:outline-hidden focus-visible:bg-pine-soft focus-visible:text-white';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if ($active ?? false) aria-current="page" @endif>
    @if ($icon)
        <x-icon :name="$icon" class="h-5 w-5" />
    @endif
    {{ $slot }}
</a>
