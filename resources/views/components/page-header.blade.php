@props(['title', 'icon' => null, 'back' => null, 'backLabel' => null])

{{-- The top of every app page: optional back link, an icon tile, the title, a line under it
     ($slot) and the page's main actions ($actions) on the end side. --}}
<div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
    <div class="min-w-0">
        @if ($back)
            <a href="{{ $back }}" class="mb-3 inline-flex items-center gap-1.5 rounded-sm text-sm font-medium text-pine/65 transition-colors hover:text-pine focus:outline-hidden focus-visible:ring-2 focus-visible:ring-pine">
                <x-icon name="arrow-back" class="h-4 w-4" />
                {{ $backLabel }}
            </a>
        @endif

        <div class="flex items-center gap-3.5">
            @if ($icon)
                <span class="ui-icon-tile h-11 w-11"><x-icon :name="$icon" class="h-[22px] w-[22px]" /></span>
            @endif

            <div class="min-w-0">
                <h1 class="break-words text-[1.75rem] font-semibold leading-tight tracking-tight text-pine">{{ $title }}</h1>
                @if (trim($slot) !== '')
                    <div class="mt-1 text-[15px] text-pine/65">{{ $slot }}</div>
                @endif
            </div>
        </div>
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-2.5">{{ $actions }}</div>
    @endisset
</div>
