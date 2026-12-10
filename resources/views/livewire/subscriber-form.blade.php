<div>
    <x-wire-modal :label="$subscriberId ? __('Edit subscriber') : __('Add subscriber')">
        <form wire:submit="save" class="p-6 sm:p-7" novalidate>
            <div class="mb-6 flex items-center gap-3">
                <span class="ui-icon-tile h-10 w-10"><x-icon :name="$subscriberId ? 'pencil' : 'user-plus'" class="h-5 w-5" /></span>
                <h2 class="text-xl font-semibold text-pine">{{ $subscriberId ? __('Edit subscriber') : __('Add subscriber') }}</h2>
            </div>

            <div class="space-y-5">
                <div>
                    <label for="sf-full_name" class="ui-label">{{ __('Full name') }}</label>
                    <input id="sf-full_name" type="text" wire:model="full_name" class="ui-input" required autocomplete="off" maxlength="255">
                    <x-input-error class="mt-2" :messages="$errors->get('full_name')" />
                </div>

                <div>
                    <label for="sf-phone" class="ui-label">{{ __('Phone') }}</label>
                    <div class="relative" dir="ltr">
                        <x-icon name="phone" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                        <input id="sf-phone" type="tel" wire:model="phone" class="ui-input ps-10" required autocomplete="off" dir="ltr" aria-describedby="sf-phone-hint">
                    </div>
                    <p id="sf-phone-hint" class="mt-1.5 text-sm text-pine/60">{{ __('Spaces, dashes and brackets are removed when saved. Each phone number can belong to one subscriber only.') }}</p>
                    <x-input-error class="mt-2" :messages="$errors->get('phone')" />
                </div>

                <div>
                    <label for="sf-email" class="ui-label">{{ __('Email') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                    <div class="relative" dir="ltr">
                        <x-icon name="mail" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                        <input id="sf-email" type="email" wire:model="email" class="ui-input ps-10" autocomplete="off" maxlength="255" dir="ltr">
                    </div>
                    <x-input-error class="mt-2" :messages="$errors->get('email')" />
                </div>

                <div>
                    <label for="sf-notes" class="ui-label">{{ __('Notes') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                    <textarea id="sf-notes" wire:model="notes" rows="3" maxlength="2000" class="ui-textarea"></textarea>
                    <x-input-error class="mt-2" :messages="$errors->get('notes')" />
                </div>
            </div>

            <div class="mt-7 flex flex-wrap items-center justify-end gap-3">
                <button type="button" class="ui-button-quiet" x-on:click="show = false">{{ __('Cancel') }}</button>
                <button type="submit" class="ui-button" wire:loading.attr="disabled" wire:target="save">
                    <x-icon :name="$subscriberId ? 'save' : 'user-plus'" class="h-[18px] w-[18px]" wire:loading.remove wire:target="save" />
                    <x-icon name="refresh" class="h-[18px] w-[18px] animate-spin" wire:loading wire:target="save" />
                    {{ $subscriberId ? __('Save changes') : __('Add subscriber') }}
                </button>
            </div>
        </form>
    </x-wire-modal>
</div>
