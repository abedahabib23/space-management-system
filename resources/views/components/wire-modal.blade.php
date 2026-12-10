@props(['model' => 'showModal', 'maxWidth' => 'lg', 'label' => null])

{{-- A modal whose open/closed state is a Livewire property ($model), so re-rendering the
     component after a request never closes or reopens it by accident. Use it inside a Livewire
     view; open it by setting the property to true in PHP. Focus is trapped while open and
     Escape or a click outside closes it. --}}
@php
    $widths = ['md' => 'sm:max-w-md', 'lg' => 'sm:max-w-lg', 'xl' => 'sm:max-w-xl', '2xl' => 'sm:max-w-2xl'];
@endphp

<div
    x-data="{ show: $wire.entangle('{{ $model }}') }"
    x-show="show"
    x-cloak
    x-on:keydown.escape.window="show = false"
    class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0"
    role="dialog"
    aria-modal="true"
    @if ($label) aria-label="{{ $label }}" @endif
>
    <div x-show="show" x-transition.opacity.duration.200ms class="fixed inset-0 bg-pine/45" x-on:click="show = false"></div>

    <div
        x-show="show"
        x-trap.noscroll="show"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        @class(['relative mb-6 overflow-hidden rounded-2xl border border-rule/80 bg-white text-pine shadow-xl sm:mx-auto sm:mt-10 sm:w-full', $widths[$maxWidth] ?? $widths['lg']])
    >
        {{ $slot }}
    </div>
</div>
