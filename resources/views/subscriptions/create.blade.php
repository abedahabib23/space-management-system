<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('subscribers.show', $subscriber) }}" class="ui-link">{{ $subscriber->full_name }}</a>
        <h1 class="mt-2 text-3xl font-semibold tracking-tight">{{ __('Add subscription') }}</h1>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        @if ($plans->isEmpty())
            <div class="ui-panel max-w-2xl p-6 sm:p-8">
                <p class="text-[15px] text-pine">{{ __('No active plans yet.') }}</p>
                @can('manage-plans')
                    <a href="{{ route('plans.create') }}" class="ui-link mt-2 inline-block">{{ __('Add plan') }}</a>
                @endcan
            </div>
        @else
            <form method="POST" action="{{ route('subscribers.subscriptions.store', $subscriber) }}" class="ui-panel max-w-2xl space-y-6 p-6 sm:p-8">
                @csrf

                <x-input-error class="text-red-700!" :messages="$errors->get('subscription')" />

                <div>
                    <label for="plan_id" class="ui-label">{{ __('Plan') }}</label>
                    <select id="plan_id" name="plan_id" class="ui-select" required>
                        <option value="" disabled @selected(old('plan_id') === null)>{{ __('Choose a plan') }}</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) old('plan_id') === (string) $plan->id)>
                                {{ $plan->name }} — {{ $plan->price }} {{ config('app.currency') }} — {{ trans_choice(':count day|:count days', $plan->duration_days, ['count' => $plan->duration_days]) }}@if ($plan->isHourBundle()) — {{ trans_choice(':count hour included|:count hours included', $plan->included_hours, ['count' => $plan->included_hours]) }}@endif
                            </option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('plan_id')" />
                </div>

                <div class="sm:w-64">
                    <label for="starts_on" class="ui-label">{{ __('Start date') }}</label>
                    <input id="starts_on" name="starts_on" type="date" class="ui-input tabular-nums" dir="ltr" min="{{ today()->format('Y-m-d') }}" value="{{ old('starts_on', today()->format('Y-m-d')) }}" required aria-describedby="starts_on-hint">
                    <p id="starts_on-hint" class="mt-1.5 text-sm text-pine/60">{{ __('The end date is calculated from the plan duration.') }}</p>
                    <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('starts_on')" />
                </div>

                <div class="flex items-center gap-5 pt-2">
                    <button type="submit" class="ui-button">{{ __('Add subscription') }}</button>
                    <a href="{{ route('subscribers.show', $subscriber) }}" class="ui-link">{{ __('Cancel') }}</a>
                </div>
            </form>
        @endif
    </div>
</x-app-layout>
