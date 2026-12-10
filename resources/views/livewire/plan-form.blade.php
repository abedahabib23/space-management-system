<div>
    <x-wire-modal :label="$planId ? __('Edit plan') : __('Add plan')" max-width="2xl">
        <form wire:submit="save" class="p-6 sm:p-7" novalidate>
            <div class="mb-6 flex items-center gap-3">
                <span class="ui-icon-tile h-10 w-10"><x-icon :name="$planId ? 'pencil' : 'layers'" class="h-5 w-5" /></span>
                <h2 class="text-xl font-semibold text-pine">{{ $planId ? __('Edit plan') : __('Add plan') }}</h2>
            </div>

            <div class="space-y-6">
                <div>
                    <label for="pf-name" class="ui-label">{{ __('Name') }}</label>
                    <input id="pf-name" type="text" wire:model="name" class="ui-input" required autocomplete="off" maxlength="255">
                    <x-input-error class="mt-2" :messages="$errors->get('name')" />
                </div>

                {{-- The unit decides which duration fields show and are sent (D-33); it's fixed once the plan is used (D-37). --}}
                <fieldset>
                    <legend class="ui-label">{{ __('Duration unit') }}</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @foreach (\App\Enums\PlanDurationUnit::cases() as $unitOption)
                            <label class="flex cursor-pointer items-center gap-3 rounded-md border border-rule bg-white px-3.5 py-3 text-[15px] text-pine transition-colors hover:border-pine/60 has-checked:border-pine has-checked:bg-paper has-checked:font-semibold has-disabled:cursor-not-allowed has-disabled:opacity-70 has-disabled:hover:border-rule">
                                <input type="radio" wire:model.live="duration_unit" value="{{ $unitOption->value }}" @disabled($unitLocked) class="size-4 border-rule text-pine focus:ring-pine">
                                <x-icon :name="$unitOption === \App\Enums\PlanDurationUnit::Hours ? 'clock' : 'calendar'" class="h-[18px] w-[18px] text-pine/60" />
                                {{ $unitOption->label() }}
                            </label>
                        @endforeach
                    </div>
                    @if ($unitLocked)
                        <p class="mt-2 flex items-start gap-1.5 text-sm text-pine/65">
                            <x-icon name="lock" class="mt-0.5 h-4 w-4 shrink-0" />
                            <span>{{ __("This plan already has subscriptions, so its duration unit can't be changed.") }}</span>
                        </p>
                    @endif
                    <x-input-error class="mt-2" :messages="$errors->get('duration_unit')" />
                </fieldset>

                <div class="grid gap-6 sm:grid-cols-3">
                    <div>
                        <label for="pf-price" class="ui-label">{{ __('Price') }} <span class="font-normal text-pine/60">({{ config('app.currency') }})</span></label>
                        <input id="pf-price" type="number" step="0.01" min="0" max="99999999.99" inputmode="decimal" wire:model="price" class="ui-input tabular-nums" required autocomplete="off" dir="ltr">
                        <x-input-error class="mt-2" :messages="$errors->get('price')" />
                    </div>

                    @if ($duration_unit === \App\Enums\PlanDurationUnit::Hours->value)
                        <div wire:key="pf-hours">
                            <label for="pf-duration_hours" class="ui-label">{{ __('Duration (hours)') }}</label>
                            <input id="pf-duration_hours" type="number" step="1" min="1" max="12" inputmode="numeric" wire:model="duration_hours" class="ui-input tabular-nums" required autocomplete="off" dir="ltr" aria-describedby="pf-duration_hours-hint">
                            <x-input-error class="mt-2" :messages="$errors->get('duration_hours')" />
                        </div>
                    @else
                        <div wire:key="pf-days">
                            <label for="pf-duration_days" class="ui-label">{{ __('Duration (days)') }}</label>
                            <input id="pf-duration_days" type="number" step="1" min="1" max="3650" inputmode="numeric" wire:model="duration_days" class="ui-input tabular-nums" required autocomplete="off" dir="ltr">
                            <x-input-error class="mt-2" :messages="$errors->get('duration_days')" />
                        </div>

                        <div wire:key="pf-freeze">
                            <label for="pf-max_freeze_days" class="ui-label">{{ __('Max freeze days') }}</label>
                            <input id="pf-max_freeze_days" type="number" step="1" min="0" inputmode="numeric" wire:model="max_freeze_days" class="ui-input tabular-nums" required autocomplete="off" dir="ltr" aria-describedby="pf-max_freeze_days-hint">
                            <x-input-error class="mt-2" :messages="$errors->get('max_freeze_days')" />
                        </div>
                    @endif
                </div>

                @if ($duration_unit === \App\Enums\PlanDurationUnit::Hours->value)
                    <p id="pf-duration_hours-hint" class="-mt-3 text-sm text-pine/60">{{ __("Hourly plans last 1 to 12 whole hours, end by midnight and can't be frozen.") }}</p>
                @else
                    <p id="pf-max_freeze_days-hint" class="-mt-3 text-sm text-pine/60">{{ __("Max freeze days: 0 means no freezing, and it can't be more than the duration.") }}</p>
                @endif

                <div>
                    <label for="pf-features" class="ui-label">{{ __('Features') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                    <textarea id="pf-features" wire:model="features" rows="4" maxlength="2000" class="ui-textarea" aria-describedby="pf-features-hint"></textarea>
                    <p id="pf-features-hint" class="mt-1.5 text-sm text-pine/60">{{ __('One feature per line. They show as a list on the plan page.') }}</p>
                    <x-input-error class="mt-2" :messages="$errors->get('features')" />
                </div>
            </div>

            <div class="mt-7 flex flex-wrap items-center justify-end gap-3">
                <button type="button" class="ui-button-quiet" x-on:click="show = false">{{ __('Cancel') }}</button>
                <button type="submit" class="ui-button" wire:loading.attr="disabled" wire:target="save">
                    <x-icon :name="$planId ? 'save' : 'plus'" class="h-[18px] w-[18px]" wire:loading.remove wire:target="save" />
                    <x-icon name="refresh" class="h-[18px] w-[18px] animate-spin" wire:loading wire:target="save" />
                    {{ $planId ? __('Save changes') : __('Add plan') }}
                </button>
            </div>
        </form>
    </x-wire-modal>
</div>
