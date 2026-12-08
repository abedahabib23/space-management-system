<x-guest-layout>
    <x-slot:heading>{{ __('Sign in') }}</x-slot:heading>
    <x-slot:intro>{{ __('Staff accounts only. If you don’t have one yet, ask an admin to add you.') }}</x-slot:intro>

    <!-- Session Status -->
    <x-auth-session-status class="mb-6 rounded-md border border-rule bg-white px-4 py-3 text-pine!" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <!-- Email Address -->
        <div>
            <label for="email" class="auth-label">{{ __('Email') }}</label>
            <input id="email" class="auth-input" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            <x-input-error :messages="$errors->get('email')" class="mt-2 text-red-700!" />
        </div>

        <!-- Password -->
        <div>
            <div class="flex items-baseline justify-between gap-4">
                <label for="password" class="auth-label">{{ __('Password') }}</label>
                @if (Route::has('password.request'))
                    <a class="auth-link" href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a>
                @endif
            </div>
            <input id="password" class="auth-input" type="password" name="password" required autocomplete="current-password">
            <x-input-error :messages="$errors->get('password')" class="mt-2 text-red-700!" />
        </div>

        <!-- Remember Me -->
        <label for="remember_me" class="flex items-center gap-2.5">
            <input id="remember_me" type="checkbox" name="remember" class="size-4 rounded-sm border-rule text-pine focus:ring-pine">
            <span class="text-sm text-pine/80">{{ __('Keep me signed in on this computer') }}</span>
        </label>

        <button type="submit" class="auth-button w-full">{{ __('Sign in') }}</button>
    </form>
</x-guest-layout>
