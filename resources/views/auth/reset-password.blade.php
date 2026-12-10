<x-guest-layout>
    <x-slot:heading>{{ __('Choose a new password') }}</x-slot:heading>
    <x-slot:intro>{{ __('You’ll use it the next time you sign in.') }}</x-slot:intro>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <!-- Email Address -->
        <div>
            <label for="email" class="ui-label">{{ __('Email') }}</label>
            <div class="relative" dir="ltr">
                <x-icon name="mail" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="email" class="ui-input ps-10" type="email" name="email" value="{{ old('email', $request->email) }}" required autofocus autocomplete="username" dir="ltr">
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div>
            <label for="password" class="ui-label">{{ __('New password') }}</label>
            <div class="relative">
                <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="password" class="ui-input ps-10" type="password" name="password" required autocomplete="new-password">
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div>
            <label for="password_confirmation" class="ui-label">{{ __('Repeat new password') }}</label>
            <div class="relative">
                <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="password_confirmation" class="ui-input ps-10" type="password" name="password_confirmation" required autocomplete="new-password">
            </div>
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <button type="submit" class="ui-button w-full">
            <x-icon name="save" class="h-[18px] w-[18px]" />
            {{ __('Save new password') }}
        </button>
    </form>
</x-guest-layout>
