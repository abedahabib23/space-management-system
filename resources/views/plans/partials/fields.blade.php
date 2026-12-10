{{-- Shared fields for the add and edit forms. $plan is null when adding. --}}
<div>
    <label for="name" class="ui-label">{{ __('Name') }}</label>
    <input id="name" name="name" type="text" class="ui-input" value="{{ old('name', $plan?->name) }}" required autofocus autocomplete="off" maxlength="255">
    <x-input-error class="mt-2" :messages="$errors->get('name')" />
</div>

{{-- The terms a plan is quoted by, side by side on wide screens. The unit decides which
     duration fields are sent: hidden fields are disabled, so they aren't submitted. --}}
@php
    $durationUnit = (string) old('duration_unit', $plan?->duration_unit?->value ?? 'days');
@endphp

<div x-data="{ unit: @js($durationUnit) }" class="space-y-6">
    <fieldset>
        <legend class="ui-label">{{ __('Duration unit') }}</legend>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            @foreach (\App\Enums\PlanDurationUnit::cases() as $unitOption)
                <label class="flex cursor-pointer items-center gap-3 rounded-md border border-rule bg-white px-3.5 py-3 text-[15px] text-pine transition-colors hover:border-pine/60 has-checked:border-pine has-checked:bg-paper has-checked:font-semibold has-disabled:cursor-not-allowed has-disabled:opacity-70 has-disabled:hover:border-rule">
                    <input type="radio" name="duration_unit" value="{{ $unitOption->value }}" x-model="unit" @checked($durationUnit === $unitOption->value) @disabled($unitLocked ?? false) class="size-4 border-rule text-pine focus:ring-pine">
                    <x-icon :name="$unitOption === \App\Enums\PlanDurationUnit::Hours ? 'clock' : 'calendar'" class="h-[18px] w-[18px] text-pine/60" />
                    {{ $unitOption->label() }}
                </label>
            @endforeach
        </div>
        @if ($unitLocked ?? false)
            <p class="mt-2 flex items-start gap-1.5 text-sm text-pine/65">
                <x-icon name="lock" class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ __("This plan already has subscriptions, so its duration unit can't be changed.") }}</span>
            </p>
        @endif
        <x-input-error class="mt-2" :messages="$errors->get('duration_unit')" />
    </fieldset>

    <div class="grid gap-6 sm:grid-cols-3">
        <div>
            <label for="price" class="ui-label">{{ __('Price') }} <span class="font-normal text-pine/60">({{ config('app.currency') }})</span></label>
            <input id="price" name="price" type="number" step="0.01" min="0" max="99999999.99" inputmode="decimal" class="ui-input tabular-nums" value="{{ old('price', $plan?->price) }}" required autocomplete="off" dir="ltr">
            <x-input-error class="mt-2" :messages="$errors->get('price')" />
        </div>

        <div x-show="unit === 'days'" @if ($durationUnit !== 'days') x-cloak @endif>
            <label for="duration_days" class="ui-label">{{ __('Duration (days)') }}</label>
            <input id="duration_days" name="duration_days" type="number" step="1" min="1" max="3650" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('duration_days', $plan?->duration_days) }}" required autocomplete="off" dir="ltr" :disabled="unit !== 'days'" @disabled($durationUnit !== 'days')>
            <x-input-error class="mt-2" :messages="$errors->get('duration_days')" />
        </div>

        <div x-show="unit === 'days'" @if ($durationUnit !== 'days') x-cloak @endif>
            <label for="max_freeze_days" class="ui-label">{{ __('Max freeze days') }}</label>
            <input id="max_freeze_days" name="max_freeze_days" type="number" step="1" min="0" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('max_freeze_days', $plan?->max_freeze_days ?? 0) }}" required autocomplete="off" dir="ltr" aria-describedby="max_freeze_days-hint" :disabled="unit !== 'days'" @disabled($durationUnit !== 'days')>
            <x-input-error class="mt-2" :messages="$errors->get('max_freeze_days')" />
        </div>

        <div x-show="unit === 'hours'" @if ($durationUnit !== 'hours') x-cloak @endif>
            <label for="duration_hours" class="ui-label">{{ __('Duration (hours)') }}</label>
            <input id="duration_hours" name="duration_hours" type="number" step="1" min="1" max="12" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('duration_hours', $plan?->duration_hours) }}" required autocomplete="off" dir="ltr" aria-describedby="duration_hours-hint" :disabled="unit !== 'hours'" @disabled($durationUnit !== 'hours')>
            <x-input-error class="mt-2" :messages="$errors->get('duration_hours')" />
        </div>
    </div>

    <p id="max_freeze_days-hint" x-show="unit === 'days'" @if ($durationUnit !== 'days') x-cloak @endif class="-mt-3 text-sm text-pine/60">{{ __("Max freeze days: 0 means no freezing, and it can't be more than the duration.") }}</p>
    <p id="duration_hours-hint" x-show="unit === 'hours'" @if ($durationUnit !== 'hours') x-cloak @endif class="-mt-3 text-sm text-pine/60">{{ __("Hourly plans last 1 to 12 whole hours, end by midnight and can't be frozen.") }}</p>
</div>

<div>
    <label for="features" class="ui-label">{{ __('Features') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
    <textarea id="features" name="features" rows="5" maxlength="2000" class="ui-textarea" aria-describedby="features-hint">{{ old('features', $plan?->features) }}</textarea>
    <p id="features-hint" class="mt-1.5 text-sm text-pine/60">{{ __('One feature per line. They show as a list on the plan page.') }}</p>
    <x-input-error class="mt-2" :messages="$errors->get('features')" />
</div>
