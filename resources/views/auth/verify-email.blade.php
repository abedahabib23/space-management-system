<x-guest-layout>
    <x-slot:heading>{{ __('Verify your email') }}</x-slot:heading>
    <x-slot:intro>{{ __('Open the verification link we emailed you. If it hasn’t arrived, we can send another one.') }}</x-slot:intro>

    @if (session('status') == 'verification-link-sent')
        <div class="mb-6 rounded-md border border-rule bg-white px-4 py-3 text-sm font-medium text-pine">
            {{ __('A new verification link is on its way to your email.') }}
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <button type="submit" class="auth-button">{{ __('Resend verification email') }}</button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="auth-link">{{ __('Sign out') }}</button>
        </form>
    </div>
</x-guest-layout>
