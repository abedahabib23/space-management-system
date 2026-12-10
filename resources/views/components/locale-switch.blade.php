{{--
    Switches the interface to the other language. The button is labelled in the language it
    switches to (written in that language, with a matching lang attribute), so it is readable
    to someone who doesn't read the current one.
--}}
@php
    $other = app()->getLocale() === 'ar' ? 'en' : 'ar';
    $names = ['ar' => 'العربية', 'en' => 'English'];
@endphp

<form method="POST" action="{{ route('locale.update') }}">
    @csrf
    <input type="hidden" name="locale" value="{{ $other }}">

    <button type="submit" lang="{{ $other }}" dir="{{ $other === 'ar' ? 'rtl' : 'ltr' }}" {{ $attributes->merge(['class' => 'rounded-sm text-sm font-medium focus:outline-hidden focus-visible:ring-2']) }}>
        {{ $names[$other] }}
    </button>
</form>
