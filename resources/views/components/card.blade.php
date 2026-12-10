@props(['title' => null, 'icon' => null, 'id' => null, 'flush' => false])

{{-- A white section on the paper background. $actions sits on the end side of the header;
     flush removes the body padding (for tables that run edge to edge). --}}
<section {{ $attributes->class(['ui-card']) }} @if ($id) aria-labelledby="{{ $id }}" @endif>
    @if ($title)
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-rule/70 px-5 py-4 sm:px-6">
            <div class="flex items-center gap-3">
                @if ($icon)
                    <span class="ui-icon-tile h-9 w-9"><x-icon :name="$icon" class="h-[18px] w-[18px]" /></span>
                @endif
                <h2 @if ($id) id="{{ $id }}" @endif class="text-lg font-semibold tracking-tight text-pine">{{ $title }}</h2>
            </div>

            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    <div @class(['px-5 py-5 sm:px-6' => ! $flush])>
        {{ $slot }}
    </div>
</section>
