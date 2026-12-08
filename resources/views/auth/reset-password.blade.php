<x-guest-layout>
    <x-slot:heading>{{ __('Choose a new password') }}</x-slot:heading>
    <x-slot:intro>{{ __('You’ll use it the next time you sign in.') }}</x-slot:intro>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <!-- Email Address -->
        <div>
            <label for="email" class="auth-label">{{ __('Email') }}</label>
            <input id="email" class="auth-input" type="email" name="email" value="{{ old('email', $request->email) }}" required autofocus autocomplete="username">
            <x-input-error :messages="$errors->get('email')" class="mt-2 text-red-700!" />
        </div>

        <!-- Password -->
        <div>
            <label for="password" class="auth-label">{{ __('New password') }}</label>
            <input id="password" class="auth-input" type="password" name="password" required autocomplete="new-password">
            <x-input-error :messages="$errors->get('password')" class="mt-2 text-red-700!" />
        </div>

        <!-- Confirm Password -->
        <div>
            <label for="password_confirmation" class="auth-label">{{ __('Repeat new password') }}</label>
            <input id="password_confirmation" class="auth-input" type="password" name="password_confirmation" required autocomplete="new-password">
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2 text-red-700!" />
        </div>

        <button type="submit" class="auth-button w-full">{{ __('Save new password') }}</button>
    </form>
</x-guest-layout>
