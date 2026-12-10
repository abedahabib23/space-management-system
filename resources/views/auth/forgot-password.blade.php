<x-guest-layout>
    <x-slot:heading>{{ __('Reset your password') }}</x-slot:heading>
    <x-slot:intro>{{ __('Enter the email you sign in with. We’ll send you a link to choose a new password.') }}</x-slot:intro>

    <!-- Session Status -->
    <x-auth-session-status class="mb-6" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <!-- Email Address -->
        <div>
            <label for="email" class="ui-label">{{ __('Email') }}</label>
            <div class="relative" dir="ltr">
                <x-icon name="mail" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="email" class="ui-input ps-10" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" dir="ltr">
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <button type="submit" class="ui-button w-full">
            <x-icon name="mail" class="h-[18px] w-[18px]" />
            {{ __('Send reset link') }}
        </button>

        <p class="text-sm text-pine/70">
            <a class="ui-link inline-flex items-center gap-1.5" href="{{ route('login') }}"><x-icon name="arrow-back" class="h-4 w-4" />{{ __('Back to sign in') }}</a>
        </p>
    </form>
</x-guest-layout>
