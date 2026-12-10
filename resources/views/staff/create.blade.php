<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Add employee')" icon="user-plus" :back="route('staff.index')" :back-label="__('Staff')" />
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <div class="ui-card max-w-2xl p-5 sm:p-6">
            <form method="POST" action="{{ route('staff.store') }}" class="space-y-6">
                @csrf

                <div>
                    <label for="name" class="ui-label">{{ __('Name') }}</label>
                    <div class="relative">
                        <x-icon name="user" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                        <input id="name" name="name" type="text" class="ui-input ps-10" value="{{ old('name') }}" required autofocus autocomplete="name">
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>

                <div>
                    <label for="email" class="ui-label">{{ __('Email') }}</label>
                    <div class="relative" dir="ltr">
                        <x-icon name="mail" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                        <input id="email" name="email" type="email" class="ui-input ps-10" value="{{ old('email') }}" required autocomplete="off" dir="ltr">
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('email')" />
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <label for="password" class="ui-label">{{ __('Password') }}</label>
                        <div class="relative">
                            <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                            <input id="password" name="password" type="password" class="ui-input ps-10" required autocomplete="new-password">
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('password')" />
                    </div>

                    <div>
                        <label for="password_confirmation" class="ui-label">{{ __('Confirm Password') }}</label>
                        <div class="relative">
                            <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                            <input id="password_confirmation" name="password_confirmation" type="password" class="ui-input ps-10" required autocomplete="new-password">
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('password_confirmation')" />
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4 border-t border-rule/70 pt-5">
                    <button type="submit" class="ui-button">
                        <x-icon name="user-plus" class="h-[18px] w-[18px]" />
                        {{ __('Create') }}
                    </button>

                    <a href="{{ route('staff.index') }}" class="ui-link">{{ __('Cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
