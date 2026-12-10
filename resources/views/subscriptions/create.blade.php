<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Add subscription')" icon="calendar-check" :back="route('subscribers.show', $subscriber)" :back-label="$subscriber->full_name" />
    </x-slot>

    @php
        $selectedUnit = $plans->firstWhere('id', (int) old('plan_id'))?->duration_unit?->value ?? 'days';
    @endphp

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        @if ($plans->isEmpty())
            <div class="ui-card max-w-2xl">
                <x-empty-state icon="layers" :title="__('No active plans yet.')">
                    @can('manage-plans')
                        <a href="{{ route('plans.create') }}" class="ui-button ui-button-sm">
                            <x-icon name="plus" class="h-4 w-4" />
                            {{ __('Add plan') }}
                        </a>
                    @endcan
                </x-empty-state>
            </div>
        @else
            <form method="POST" action="{{ route('subscribers.subscriptions.store', $subscriber) }}" class="ui-card max-w-2xl space-y-6 p-5 sm:p-8" x-data="{ unit: @js($selectedUnit) }">
                @csrf

                @if ($dayPlansBlocked)
                    <p class="flex items-start gap-2.5 rounded-lg border border-rule/80 bg-paper px-4 py-3 text-[15px] text-pine/85">
                        <x-icon name="info" class="mt-0.5 h-[18px] w-[18px] shrink-0 text-citrus-deep" />
                        <span>{{ __('This subscriber already has a current subscription, so only hourly plans can be added now.') }}</span>
                    </p>
                @endif

                <x-input-error class="text-red-700!" :messages="$errors->get('subscription')" />

                <div>
                    <label for="plan_id" class="ui-label">{{ __('Plan') }}</label>
                    <select id="plan_id" name="plan_id" class="ui-select" required @change="unit = $event.target.selectedOptions[0]?.dataset.unit ?? 'days'">
                        <option value="" disabled @selected(old('plan_id') === null)>{{ __('Choose a plan') }}</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" data-unit="{{ $plan->duration_unit?->value ?? 'days' }}" @selected((string) old('plan_id') === (string) $plan->id)>
                                {{ $plan->name }} — {{ $plan->price }} {{ config('app.currency') }} — {{ $plan->durationLabel() }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2" :messages="$errors->get('plan_id')" />
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <label for="starts_on" class="ui-label">{{ __('Start date') }}</label>
                        <div class="relative" dir="ltr">
                            <x-icon name="calendar" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                            <input id="starts_on" name="starts_on" type="date" class="ui-input ps-10 tabular-nums" dir="ltr" min="{{ today()->format('Y-m-d') }}" value="{{ old('starts_on', today()->format('Y-m-d')) }}" required aria-describedby="starts_on-hint">
                        </div>
                        <p id="starts_on-hint" class="mt-1.5 text-sm text-pine/60">{{ __('The end date is calculated from the plan duration.') }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('starts_on')" />
                    </div>

                    <div x-show="unit === 'hours'" @if ($selectedUnit !== 'hours') x-cloak @endif>
                        <label for="start_time" class="ui-label">{{ __('Start time') }}</label>
                        <div class="relative" dir="ltr">
                            <x-icon name="clock" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                            <input id="start_time" name="start_time" type="time" step="60" class="ui-input ps-10 tabular-nums" dir="ltr" value="{{ old('start_time') }}" required :disabled="unit !== 'hours'" @disabled($selectedUnit !== 'hours') aria-describedby="start_time-hint">
                        </div>
                        <p id="start_time-hint" class="mt-1.5 text-sm text-pine/60">{{ __("For an hourly plan, the end time is the start time plus the plan's hours.") }}</p>
                        <x-input-error class="mt-2" :messages="$errors->get('start_time')" />
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-5 border-t border-rule/70 pt-6">
                    <button type="submit" class="ui-button">
                        <x-icon name="plus" class="h-[18px] w-[18px]" />
                        {{ __('Add subscription') }}
                    </button>
                    <a href="{{ route('subscribers.show', $subscriber) }}" class="ui-link">{{ __('Cancel') }}</a>
                </div>
            </form>
        @endif
    </div>
</x-app-layout>
