<x-guest-layout>
    <x-slot:heading>{{ __('Confirm your password') }}</x-slot:heading>
    <x-slot:intro>{{ __('This page needs your password again before you continue.') }}</x-slot:intro>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
        @csrf

        <!-- Password -->
        <div>
            <label for="password" class="auth-label">{{ __('Password') }}</label>
            <input id="password" class="auth-input" type="password" name="password" required autofocus autocomplete="current-password">
            <x-input-error :messages="$errors->get('password')" class="mt-2 text-red-700!" />
        </div>

        <button type="submit" class="auth-button w-full">{{ __('Confirm') }}</button>
    </form>
</x-guest-layout>
