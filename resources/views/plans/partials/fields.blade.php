{{-- Shared fields for the add and edit forms. $plan is null when adding. --}}
<div>
    <label for="name" class="ui-label">{{ __('Name') }}</label>
    <input id="name" name="name" type="text" class="ui-input" value="{{ old('name', $plan?->name) }}" required autofocus autocomplete="off" maxlength="255">
    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('name')" />
</div>

{{-- The three terms a plan is quoted by, side by side on wide screens. --}}
<div class="grid gap-6 sm:grid-cols-3">
    <div>
        <label for="price" class="ui-label">{{ __('Price') }} <span class="font-normal text-pine/60">({{ config('app.currency') }})</span></label>
        <input id="price" name="price" type="number" step="0.01" min="0" max="99999999.99" inputmode="decimal" class="ui-input tabular-nums" value="{{ old('price', $plan?->price) }}" required autocomplete="off" dir="ltr">
        <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('price')" />
    </div>

    <div>
        <label for="duration_days" class="ui-label">{{ __('Duration (days)') }}</label>
        <input id="duration_days" name="duration_days" type="number" step="1" min="1" max="3650" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('duration_days', $plan?->duration_days) }}" required autocomplete="off" dir="ltr">
        <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('duration_days')" />
    </div>

    <div>
        <label for="max_freeze_days" class="ui-label">{{ __('Max freeze days') }}</label>
        <input id="max_freeze_days" name="max_freeze_days" type="number" step="1" min="0" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('max_freeze_days', $plan?->max_freeze_days ?? 0) }}" required autocomplete="off" dir="ltr" aria-describedby="max_freeze_days-hint">
        <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('max_freeze_days')" />
    </div>
</div>

<p id="max_freeze_days-hint" class="-mt-3 text-sm text-pine/60">{{ __("Max freeze days: 0 means no freezing, and it can't be more than the duration.") }}</p>

<div class="sm:w-1/3">
    <label for="included_hours" class="ui-label">{{ __('Hours included') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
    <input id="included_hours" name="included_hours" type="number" step="1" min="1" max="9999" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('included_hours', $plan?->included_hours) }}" autocomplete="off" dir="ltr" aria-describedby="included_hours-hint">
    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('included_hours')" />
</div>

<p id="included_hours-hint" class="-mt-3 text-sm text-pine/60">{{ __('For an hours bundle: the hours to use within the duration. Leave empty for unlimited access during the plan\'s days.') }}</p>

<div>
    <label for="features" class="ui-label">{{ __('Features') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
    <textarea id="features" name="features" rows="5" maxlength="2000" class="ui-textarea" aria-describedby="features-hint">{{ old('features', $plan?->features) }}</textarea>
    <p id="features-hint" class="mt-1.5 text-sm text-pine/60">{{ __('One feature per line. They show as a list on the plan page.') }}</p>
    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('features')" />
</div>
