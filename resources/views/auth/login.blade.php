<x-guest-layout>
    <x-slot:heading>{{ __('Sign in') }}</x-slot:heading>
    <x-slot:intro>{{ __('Staff accounts only. If you don’t have one yet, ask an admin to add you.') }}</x-slot:intro>

    <!-- Session Status -->
    <x-auth-session-status class="mb-6" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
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

        <!-- Password -->
        <div>
            <div class="flex items-baseline justify-between gap-4">
                <label for="password" class="ui-label">{{ __('Password') }}</label>
                @if (Route::has('password.request'))
                    <a class="ui-link" href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a>
                @endif
            </div>
            <div class="relative">
                <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="password" class="ui-input ps-10" type="password" name="password" required autocomplete="current-password">
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <label for="remember_me" class="flex items-center gap-2.5">
            <input id="remember_me" type="checkbox" name="remember" class="size-4 rounded-sm border-rule text-pine focus:ring-pine">
            <span class="text-sm text-pine/80">{{ __('Keep me signed in on this computer') }}</span>
        </label>

        <button type="submit" class="ui-button w-full">
            {{ __('Sign in') }}
            <x-icon name="log-in" class="h-[18px] w-[18px]" />
        </button>
    </form>
</x-guest-layout>
