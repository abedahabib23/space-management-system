<x-guest-layout>
    <x-slot:heading>{{ __('Verify your email') }}</x-slot:heading>
    <x-slot:intro>{{ __('Open the verification link we emailed you. If it hasn’t arrived, we can send another one.') }}</x-slot:intro>

    @if (session('status') == 'verification-link-sent')
        <x-auth-session-status class="mb-6" :status="__('A new verification link is on its way to your email.')" />
    @endif

    <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <button type="submit" class="ui-button">
                <x-icon name="mail" class="h-[18px] w-[18px]" />
                {{ __('Resend verification email') }}
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="ui-link inline-flex items-center gap-1.5">
                <x-icon name="log-out" class="h-4 w-4" />
                {{ __('Sign out') }}
            </button>
        </form>
    </div>
</x-guest-layout>
