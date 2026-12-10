<div>
    <x-wire-modal :label="__('Add subscription')">
        <div class="p-6 sm:p-7">
            <div class="mb-6 flex items-center gap-3">
                <span class="ui-icon-tile h-10 w-10"><x-icon name="calendar-check" class="h-5 w-5" /></span>
                <h2 class="text-xl font-semibold text-pine">{{ __('Add subscription') }}</h2>
            </div>

            @if ($refusal !== null)
                <p class="flex items-start gap-2.5 rounded-lg border border-rule/80 bg-paper px-4 py-3 text-[15px] text-pine/85">
                    <x-icon name="info" class="mt-0.5 h-[18px] w-[18px] shrink-0 text-citrus-deep" />
                    <span>{{ $refusal }}</span>
                </p>

                <div class="mt-7 flex justify-end">
                    <button type="button" class="ui-button-quiet" x-on:click="show = false">{{ __('Close') }}</button>
                </div>
            @elseif ($this->plans->isEmpty())
                <x-empty-state icon="layers" :title="__('No active plans yet.')">
                    @can('manage-plans')
                        <a href="{{ route('plans.create') }}" class="ui-button ui-button-sm">
                            <x-icon name="plus" class="h-4 w-4" />
                            {{ __('Add plan') }}
                        </a>
                    @endcan
                </x-empty-state>

                <div class="mt-7 flex justify-end">
                    <button type="button" class="ui-button-quiet" x-on:click="show = false">{{ __('Close') }}</button>
                </div>
            @else
                <form wire:submit="save" class="space-y-5" novalidate>
                    @if ($dayPlansBlocked)
                        <p class="flex items-start gap-2.5 rounded-lg border border-rule/80 bg-paper px-4 py-3 text-[15px] text-pine/85">
                            <x-icon name="info" class="mt-0.5 h-[18px] w-[18px] shrink-0 text-citrus-deep" />
                            <span>{{ __('This subscriber already has a current subscription, so only hourly plans can be added now.') }}</span>
                        </p>
                    @endif

                    <x-input-error class="text-red-700!" :messages="$errors->get('subscription')" />

                    <div>
                        <label for="ssf-plan_id" class="ui-label">{{ __('Plan') }}</label>
                        <select id="ssf-plan_id" wire:model.live="plan_id" class="ui-select" required>
                            <option value="" disabled>{{ __('Choose a plan') }}</option>
                            @foreach ($this->plans as $plan)
                                <option value="{{ $plan->id }}" wire:key="ssf-plan-{{ $plan->id }}">
                                    {{ $plan->name }} — {{ $plan->price }} {{ config('app.currency') }} — {{ $plan->durationLabel() }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('plan_id')" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="ssf-starts_on" class="ui-label">{{ __('Start date') }}</label>
                            <div class="relative" dir="ltr">
                                <x-icon name="calendar" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                                <input id="ssf-starts_on" type="date" wire:model="starts_on" class="ui-input ps-10 tabular-nums" dir="ltr" min="{{ today()->format('Y-m-d') }}" required aria-describedby="ssf-starts_on-hint">
                            </div>
                            <p id="ssf-starts_on-hint" class="mt-1.5 text-sm text-pine/60">{{ __('The end date is calculated from the plan duration.') }}</p>
                            <x-input-error class="mt-2" :messages="$errors->get('starts_on')" />
                        </div>

                        @if ($this->isHourly)
                            <div>
                                <label for="ssf-start_time" class="ui-label">{{ __('Start time') }}</label>
                                <div class="relative" dir="ltr">
                                    <x-icon name="clock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                                    <input id="ssf-start_time" type="time" step="60" wire:model="start_time" class="ui-input ps-10 tabular-nums" dir="ltr" required aria-describedby="ssf-start_time-hint">
                                </div>
                                <p id="ssf-start_time-hint" class="mt-1.5 text-sm text-pine/60">{{ __("For an hourly plan, the end time is the start time plus the plan's hours.") }}</p>
                                <x-input-error class="mt-2" :messages="$errors->get('start_time')" />
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                        <button type="button" class="ui-button-quiet" x-on:click="show = false">{{ __('Cancel') }}</button>
                        <button type="submit" class="ui-button" wire:loading.attr="disabled" wire:target="save">
                            <x-icon name="plus" class="h-[18px] w-[18px]" wire:loading.remove wire:target="save" />
                            <x-icon name="refresh" class="h-[18px] w-[18px] animate-spin" wire:loading wire:target="save" />
                            {{ __('Add subscription') }}
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </x-wire-modal>
</div>
