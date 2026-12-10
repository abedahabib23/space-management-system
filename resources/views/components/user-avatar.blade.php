@props(['user', 'size' => 'h-8 w-8 text-sm'])

{{-- The staff member's photo, or the first letter of the name when there is none. --}}
@if ($user->photoUrl() !== null)
    <img src="{{ $user->photoUrl() }}" alt="{{ $user->name }}" {{ $attributes->merge(['class' => "$size shrink-0 rounded-full object-cover"]) }}>
@else
    <span aria-hidden="true" {{ $attributes->merge(['class' => "$size inline-flex shrink-0 items-center justify-center rounded-full bg-sage/30 font-semibold text-pine"]) }}>{{ $user->initial() }}</span>
@endif
