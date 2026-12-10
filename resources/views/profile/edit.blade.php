<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Profile')" icon="user">
            <span dir="ltr">{{ $user->email }}</span>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            @include('profile.partials.update-profile-information-form')

            @include('profile.partials.update-password-form')
        </div>
    </div>
</x-app-layout>
