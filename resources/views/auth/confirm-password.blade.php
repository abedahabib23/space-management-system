<x-guest-layout>
    <x-slot:heading>{{ __('Confirm your password') }}</x-slot:heading>
    <x-slot:intro>{{ __('This page needs your password again before you continue.') }}</x-slot:intro>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
        @csrf

        <!-- Password -->
        <div>
            <label for="password" class="ui-label">{{ __('Password') }}</label>
            <div class="relative">
                <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="password" class="ui-input ps-10" type="password" name="password" required autofocus autocomplete="current-password">
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <button type="submit" class="ui-button w-full">
            <x-icon name="check" class="h-[18px] w-[18px]" />
            {{ __('Confirm') }}
        </button>
    </form>
</x-guest-layout>
