@props(['minutes'])

{{-- A length of time given in minutes, shown as hours and minutes ("2 h 30 min"). --}}
@php
    $hours = intdiv((int) $minutes, 60);
    $rest = (int) $minutes % 60;
@endphp

<span {{ $attributes->merge(['class' => 'tabular-nums']) }}>{{ match (true) {
    $rest === 0 => __(':hours h', ['hours' => $hours]),
    $hours === 0 => __(':minutes min', ['minutes' => $rest]),
    default => __(':hours h :minutes min', ['hours' => $hours, 'minutes' => $rest]),
} }}</span>
