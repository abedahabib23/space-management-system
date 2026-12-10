@props(['icon' => 'inbox', 'title', 'text' => null])

{{-- What a list shows when it has nothing in it: an invitation to act, not a dead end. --}}
<div {{ $attributes->class(['flex flex-col items-center px-6 py-12 text-center']) }}>
    <span class="ui-icon-tile h-12 w-12 bg-paper!"><x-icon :name="$icon" class="h-6 w-6" /></span>
    <p class="mt-4 text-[15px] font-semibold text-pine">{{ $title }}</p>
    @if ($text)
        <p class="mt-1 max-w-sm text-sm text-pine/65">{{ $text }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
