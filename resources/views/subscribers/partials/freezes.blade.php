{{-- Freeze and renewal: for each subscription that can be frozen or renewed, its open freezes,
     the freeze form and the renew button (or why not), then the freeze history.
     A refusal whose form is no longer drawn (a double click, or a change by someone else)
     is shown at the top of the section, so it never disappears silently.
     A single PHP block on purpose: see GOTCHA-005. --}}
@php
    $openFreezeStatuses = [\App\Enums\FreezeStatus::Planned, \App\Enums\FreezeStatus::Running];
    $freezeCandidates = $subscriber->subscriptions->filter(fn ($subscription) => array_key_exists($subscription->id, $freezeRefusals) || array_key_exists($subscription->id, $renewalRefusals));
    $drawnBags = $freezeCandidates->toBase()
        ->flatMap(fn ($subscription) => array_merge(
            ['freeze-'.$subscription->id, 'renew-'.$subscription->id],
            $subscription->freezes->filter(fn ($freeze) => in_array($freeze->status, $openFreezeStatuses, true))->map(fn ($freeze) => 'unfreeze-'.$freeze->id)->all()
        ))
        ->all();
    $orphanErrors = collect($errors->getBags())
        ->filter(fn ($bag, $name) => (str_starts_with($name, 'freeze-') || str_starts_with($name, 'unfreeze-') || str_starts_with($name, 'renew-')) && ! in_array($name, $drawnBags, true))
        ->flatMap(fn ($bag) => $bag->all())
        ->all();
    $freezeHistory = $subscriber->subscriptions->flatMap->freezes->sortBy([['starts_on', 'desc'], ['id', 'desc']]);
    $todayDate = today()->format('Y-m-d');
@endphp

<section aria-labelledby="freezes-heading" class="ui-panel">
    <div class="p-6 sm:px-8">
        <h2 id="freezes-heading" class="text-lg font-semibold">{{ __('Freeze and renewal') }}</h2>
    </div>

    @if ($orphanErrors !== [])
        <div class="px-6 pb-4 sm:px-8">
            <x-input-error class="text-red-700!" :messages="$orphanErrors" />
        </div>
    @endif

    @foreach ($freezeCandidates as $subscription)
        @php($freezeErrors = $errors->getBag('freeze-'.$subscription->id))
        @php($renewErrors = $errors->getBag('renew-'.$subscription->id))

        <div class="border-t border-rule px-6 py-5 sm:px-8">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="font-semibold">{{ $subscription->plan->name }}</h3>
                    <p class="mt-1 text-sm text-pine/60">
                        <span dir="ltr">{{ $subscription->starts_on->format('Y-m-d') }} – {{ $subscription->ends_on->format('Y-m-d') }}</span>
                        · {{ $subscription->status->label() }}
                    </p>
                </div>

                <p class="text-[15px] text-pine/80">{{ __('Freeze days used: :used of :max', ['used' => $subscription->freezeDaysUsed(), 'max' => $subscription->max_freeze_days_snapshot]) }}</p>
            </div>

            @foreach ($subscription->freezes as $freeze)
                @continue(! in_array($freeze->status, $openFreezeStatuses, true))

                @php($isRunning = $freeze->status === \App\Enums\FreezeStatus::Running)
                @php($unfreezeErrors = $errors->getBag('unfreeze-'.$freeze->id))

                <div class="mt-4 flex flex-wrap items-center gap-3 text-[15px]">
                    <span class="font-medium">{{ $freeze->status->label() }}</span>
                    <span class="tabular-nums text-pine/80"><span dir="ltr">{{ $freeze->starts_on->format('Y-m-d') }} – {{ $freeze->ends_on->format('Y-m-d') }}</span></span>
                    <span class="text-sm text-pine/60">{{ trans_choice(':count day|:count days', $freeze->days) }}</span>

                    <form method="POST" action="{{ route('freezes.unfreeze', $freeze) }}" onsubmit="return confirm(@js($isRunning ? __('Unfreeze this subscription?') : __('Cancel this freeze?')))">
                        @csrf
                        @method('PATCH')

                        <button type="submit" class="ui-button-quiet">{{ $isRunning ? __('Unfreeze') : __('Cancel freeze') }}</button>
                    </form>
                </div>

                @if ($unfreezeErrors->any())
                    <x-input-error class="mt-2 text-red-700!" :messages="$unfreezeErrors->all()" />
                @endif
            @endforeach

            @if (array_key_exists($subscription->id, $freezeRefusals))
                <h4 class="mt-5 text-sm font-semibold text-pine/80">{{ __('Freeze subscription') }}</h4>

                @if ($freezeRefusals[$subscription->id] === null)
                    <form method="POST" action="{{ route('subscriptions.freezes.store', $subscription) }}" class="mt-3 flex flex-wrap items-end gap-4">
                        @csrf

                        <div>
                            <label for="freeze_starts_on-{{ $subscription->id }}" class="ui-label">{{ __('From') }}</label>
                            <input id="freeze_starts_on-{{ $subscription->id }}" name="starts_on" type="date" class="ui-input" value="{{ $freezeErrors->any() ? old('starts_on', $todayDate) : $todayDate }}" min="{{ $todayDate }}" max="{{ $subscription->ends_on->format('Y-m-d') }}" required dir="ltr">
                        </div>

                        <div>
                            <label for="freeze_ends_on-{{ $subscription->id }}" class="ui-label">{{ __('To') }}</label>
                            <input id="freeze_ends_on-{{ $subscription->id }}" name="ends_on" type="date" class="ui-input" value="{{ $freezeErrors->any() ? old('ends_on') : '' }}" min="{{ $todayDate }}" max="{{ $subscription->ends_on->format('Y-m-d') }}" required dir="ltr">
                        </div>

                        <div class="w-64">
                            <label for="freeze_reason-{{ $subscription->id }}" class="ui-label">{{ __('Reason') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                            <textarea id="freeze_reason-{{ $subscription->id }}" name="reason" rows="1" maxlength="500" class="ui-textarea">{{ $freezeErrors->any() ? old('reason') : '' }}</textarea>
                        </div>

                        <button type="submit" class="ui-button">{{ __('Freeze') }}</button>
                    </form>
                @else
                    <p class="mt-2 text-[15px] text-pine/70">{{ $freezeRefusals[$subscription->id] }}</p>
                @endif
            @endif

            @if ($freezeErrors->any())
                <x-input-error class="mt-3 text-red-700!" :messages="$freezeErrors->all()" />
            @endif

            @if (array_key_exists($subscription->id, $renewalRefusals))
                <h4 class="mt-5 text-sm font-semibold text-pine/80">{{ __('Renew subscription') }}</h4>

                @if ($renewalRefusals[$subscription->id] === null)
                    <form method="POST" action="{{ route('subscriptions.renew', $subscription) }}" class="mt-3" onsubmit="return confirm(@js(__('Renew this subscription?')))">
                        @csrf

                        <button type="submit" class="ui-button">{{ __('Renew') }}</button>
                    </form>
                @else
                    <p class="mt-2 text-[15px] text-pine/70">{{ $renewalRefusals[$subscription->id] }}</p>
                @endif
            @endif

            @if ($renewErrors->any())
                <x-input-error class="mt-3 text-red-700!" :messages="$renewErrors->all()" />
            @endif
        </div>
    @endforeach

    <h3 class="border-t border-rule px-6 pb-2 pt-5 text-sm font-semibold text-pine/80 sm:px-8">{{ __('Freeze history') }}</h3>

    @if ($freezeHistory->isEmpty())
        <p class="px-6 pb-6 text-[15px] text-pine/70 sm:px-8">{{ __('No freezes yet.') }}</p>
    @else
        <div class="relative overflow-x-auto">
            <table class="min-w-full text-[15px]">
                <thead>
                    <tr class="text-sm text-pine/60">
                        <th scope="col" class="px-6 py-3 text-start font-medium sm:ps-8">{{ __('Plan') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('From') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('To') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Days') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Status') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Reason') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Frozen by') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium sm:pe-8">{{ __('Unfrozen by') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($freezeHistory as $freeze)
                        <tr class="border-t border-rule align-top">
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80 sm:ps-8">{{ $subscriptionsById->get($freeze->subscription_id)?->plan->name }}</td>
                            <td class="whitespace-nowrap px-6 py-3 tabular-nums text-pine/80"><span dir="ltr">{{ $freeze->starts_on->format('Y-m-d') }}</span></td>
                            <td class="whitespace-nowrap px-6 py-3 tabular-nums text-pine/80"><span dir="ltr">{{ $freeze->ends_on->format('Y-m-d') }}</span></td>
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80">{{ trans_choice(':count day|:count days', $freeze->days) }}</td>
                            <td class="whitespace-nowrap px-6 py-3 text-sm">{{ $freeze->status->label() }}</td>
                            <td class="px-6 py-3 text-pine/80"><p class="max-w-xs whitespace-pre-line">{{ $freeze->reason ?? '—' }}</p></td>
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80">{{ $freeze->performer?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80 sm:pe-8">
                                @if ($freeze->unfrozen_by)
                                    {{ $freeze->unfrozenBy?->name ?? '—' }} ·
                                    <span dir="ltr" class="tabular-nums">{{ $freeze->unfrozen_on?->format('Y-m-d') }}</span>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
