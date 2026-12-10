<x-card :title="__('Update Password')" icon="lock" id="update-password-heading">
    <p class="text-sm text-pine/65">
        {{ __('Ensure your account is using a long, random password to stay secure.') }}
    </p>

    <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-6">
        @csrf
        @method('put')

        <div>
            <label for="update_password_current_password" class="ui-label">{{ __('Current Password') }}</label>
            <div class="relative">
                <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="update_password_current_password" name="current_password" type="password" class="ui-input ps-10" autocomplete="current-password">
            </div>
            <x-input-error :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
        </div>

        <div>
            <label for="update_password_password" class="ui-label">{{ __('New Password') }}</label>
            <div class="relative">
                <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="update_password_password" name="password" type="password" class="ui-input ps-10" autocomplete="new-password">
            </div>
            <x-input-error :messages="$errors->updatePassword->get('password')" class="mt-2" />
        </div>

        <div>
            <label for="update_password_password_confirmation" class="ui-label">{{ __('Confirm Password') }}</label>
            <div class="relative">
                <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                <input id="update_password_password_confirmation" name="password_confirmation" type="password" class="ui-input ps-10" autocomplete="new-password">
            </div>
            <x-input-error :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex flex-wrap items-center gap-4 border-t border-rule/70 pt-5">
            <button type="submit" class="ui-button">
                <x-icon name="save" class="h-[18px] w-[18px]" />
                {{ __('Save') }}
            </button>

            @if (session('status') === 'password-updated')
                <p
                    x-data="{ show: true }" role="status"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="inline-flex items-center gap-1.5 text-sm font-semibold text-leaf"
                ><x-icon name="circle-check" class="h-4 w-4" />{{ __('Saved.') }}</p>
            @endif
        </div>
    </form>
</x-card>
