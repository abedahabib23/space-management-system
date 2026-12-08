<x-guest-layout>
    <x-slot:heading>{{ __('Reset your password') }}</x-slot:heading>
    <x-slot:intro>{{ __('Enter the email you sign in with. We’ll send you a link to choose a new password.') }}</x-slot:intro>

    <!-- Session Status -->
    <x-auth-session-status class="mb-6 rounded-md border border-rule bg-white px-4 py-3 text-pine!" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <!-- Email Address -->
        <div>
            <label for="email" class="ui-label">{{ __('Email') }}</label>
            <input id="email" class="ui-input" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr">
            <x-input-error :messages="$errors->get('email')" class="mt-2 text-red-700!" />
        </div>

        <button type="submit" class="ui-button w-full">{{ __('Send reset link') }}</button>

        <p class="text-sm text-pine/70">
            <a class="ui-link" href="{{ route('login') }}">{{ __('Back to sign in') }}</a>
        </p>
    </form>
</x-guest-layout>
