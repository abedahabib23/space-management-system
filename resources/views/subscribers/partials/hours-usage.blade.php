{{-- Hours bundle of the current subscription: balance, a form to record time used, and the entries. --}}
@php($remaining = $subscription->remainingMinutes())

<section aria-labelledby="hours-heading" class="ui-panel">
    <div class="flex flex-wrap items-baseline justify-between gap-4 p-6 sm:px-8">
        <div>
            <h2 id="hours-heading" class="text-lg font-semibold">{{ __('Hours usage') }}</h2>
            <p class="mt-1 text-sm text-pine/60">{{ $subscription->plan->name }}</p>
        </div>

        <p class="text-[15px]">
            <span class="text-2xl font-semibold"><x-duration :minutes="$remaining" /></span>
            <span class="text-pine/60">{{ __('left of') }} <x-duration :minutes="$subscription->included_minutes_snapshot" /></span>
        </p>
    </div>

    <div class="border-t border-rule px-6 py-5 sm:px-8">
        @if ($subscription->canRecordUsage())
            <form method="POST" action="{{ route('subscriptions.usages.store', $subscription) }}" class="flex flex-wrap items-end gap-4">
                @csrf

                <div>
                    <label for="used_on" class="ui-label">{{ __('Date') }}</label>
                    <input id="used_on" name="used_on" type="date" class="ui-input" value="{{ old('used_on', $subscription->lastUsageDate()->format('Y-m-d')) }}" min="{{ $subscription->starts_on->format('Y-m-d') }}" max="{{ $subscription->lastUsageDate()->format('Y-m-d') }}" required dir="ltr">
                </div>

                <div class="w-24">
                    <label for="hours" class="ui-label">{{ __('Hours') }}</label>
                    <input id="hours" name="hours" type="number" step="1" min="0" max="999" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('hours', 0) }}" required dir="ltr">
                </div>

                <div class="w-24">
                    <label for="minutes" class="ui-label">{{ __('Minutes') }}</label>
                    <input id="minutes" name="minutes" type="number" step="1" min="0" max="59" inputmode="numeric" class="ui-input tabular-nums" value="{{ old('minutes', 0) }}" required dir="ltr">
                </div>

                <button type="submit" class="ui-button">{{ __('Record hours') }}</button>
            </form>
        @elseif (! $subscription->subscriber->is_active)
            <p class="text-[15px] text-pine/70">{{ __("Hours can't be recorded for an inactive subscriber.") }}</p>
        @elseif ($remaining === 0)
            <p class="text-[15px] text-pine/70">{{ __('All hours are used. The subscription stays active until its end date.') }}</p>
        @else
            <p class="text-[15px] text-pine/70">{{ __('Hours can be recorded once the subscription is active.') }}</p>
        @endif

        <x-input-error class="mt-3 text-red-700!" :messages="array_merge($errors->get('usage'), $errors->get('used_on'), $errors->get('hours'), $errors->get('minutes'))" />
    </div>

    @if ($subscription->usages->isEmpty())
        <p class="border-t border-rule px-6 py-5 text-[15px] text-pine/70 sm:px-8">{{ __('No hours recorded yet.') }}</p>
    @else
        <div class="relative overflow-x-auto border-t border-rule">
            <table class="min-w-full text-[15px]">
                <thead>
                    <tr class="text-sm text-pine/60">
                        <th scope="col" class="px-6 py-3 text-start font-medium sm:ps-8">{{ __('Date') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Time used') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Recorded by') }}</th>
                        <th scope="col" class="px-6 py-3 text-end font-medium sm:pe-8"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($subscription->usages as $usage)
                        <tr class="border-t border-rule">
                            <td class="whitespace-nowrap px-6 py-3 tabular-nums text-pine/80 sm:ps-8"><span dir="ltr">{{ $usage->used_on->format('Y-m-d') }}</span></td>
                            <td class="whitespace-nowrap px-6 py-3 font-medium"><x-duration :minutes="$usage->minutes" /></td>
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80">{{ $usage->creator?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap px-6 py-2 text-end sm:pe-8">
                                @can('delete-usage')
                                    <form method="POST" action="{{ route('usages.destroy', $usage) }}" onsubmit="return confirm(@js(__('Delete this entry? Its time goes back to the balance.')))">
                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" class="ui-button-danger">{{ __('Delete') }}</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
