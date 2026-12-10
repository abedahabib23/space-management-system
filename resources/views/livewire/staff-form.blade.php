<div>
    <x-wire-modal :label="__('Add employee')">
        <form wire:submit="save" class="p-6 sm:p-7" novalidate>
            <div class="mb-6 flex items-center gap-3">
                <span class="ui-icon-tile h-10 w-10"><x-icon name="user-plus" class="h-5 w-5" /></span>
                <h2 class="text-xl font-semibold text-pine">{{ __('Add employee') }}</h2>
            </div>

            <div class="space-y-5">
                <div>
                    <label for="stf-name" class="ui-label">{{ __('Name') }}</label>
                    <div class="relative">
                        <x-icon name="user" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                        <input id="stf-name" type="text" wire:model="name" class="ui-input ps-10" required autocomplete="off" maxlength="255">
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>

                <div>
                    <label for="stf-email" class="ui-label">{{ __('Email') }}</label>
                    <div class="relative" dir="ltr">
                        <x-icon name="mail" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                        <input id="stf-email" type="email" wire:model="email" class="ui-input ps-10" required autocomplete="off" maxlength="255" dir="ltr">
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('email')" />
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="stf-password" class="ui-label">{{ __('Password') }}</label>
                        <div class="relative">
                            <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                            <input id="stf-password" type="password" wire:model="password" class="ui-input ps-10" required autocomplete="new-password">
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('password')" />
                    </div>

                    <div>
                        <label for="stf-password_confirmation" class="ui-label">{{ __('Confirm Password') }}</label>
                        <div class="relative">
                            <x-icon name="lock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                            <input id="stf-password_confirmation" type="password" wire:model="password_confirmation" class="ui-input ps-10" required autocomplete="new-password">
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('password_confirmation')" />
                    </div>
                </div>
            </div>

            <div class="mt-7 flex flex-wrap items-center justify-end gap-3">
                <button type="button" class="ui-button-quiet" x-on:click="show = false">{{ __('Cancel') }}</button>
                <button type="submit" class="ui-button" wire:loading.attr="disabled" wire:target="save">
                    <x-icon name="user-plus" class="h-[18px] w-[18px]" wire:loading.remove wire:target="save" />
                    <x-icon name="refresh" class="h-[18px] w-[18px] animate-spin" wire:loading wire:target="save" />
                    {{ __('Add employee') }}
                </button>
            </div>
        </form>
    </x-wire-modal>
</div>
