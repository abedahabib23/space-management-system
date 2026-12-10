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

<x-card :title="__('Freeze and renewal')" icon="snowflake" id="freezes-heading" flush>
    <div class="divide-y divide-rule/70">
        @if ($orphanErrors !== [])
            <div class="px-5 py-4 sm:px-6">
                <x-input-error class="text-red-700!" :messages="$orphanErrors" />
            </div>
        @endif

        @foreach ($freezeCandidates as $subscription)
            @php($freezeErrors = $errors->getBag('freeze-'.$subscription->id))
            @php($renewErrors = $errors->getBag('renew-'.$subscription->id))

            <div class="px-5 py-5 sm:px-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-[15px] font-semibold text-pine">{{ $subscription->plan->name }}</h3>
                        <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm tabular-nums text-pine/65">
                            @if ($subscription->isHourly())
                                <span dir="ltr">{{ $subscription->starts_on->format('Y-m-d') }} {{ $subscription->timeRange() }}</span>
                            @else
                                <span dir="ltr">{{ $subscription->starts_on->format('Y-m-d') }} – {{ $subscription->ends_on->format('Y-m-d') }}</span>
                            @endif
                            <x-status-badge :status="$subscription->status" />
                        </p>
                    </div>

                    @unless ($subscription->isHourly())
                        <p class="inline-flex items-center gap-1.5 rounded-full bg-paper px-3 py-1.5 text-sm text-pine/75">
                            <x-icon name="snowflake" class="h-4 w-4 text-pine/50" />
                            {{ __('Freeze days used: :used of :max', ['used' => $subscription->freezeDaysUsed(), 'max' => $subscription->max_freeze_days_snapshot]) }}
                        </p>
                    @endunless
                </div>

                @foreach ($subscription->freezes as $freeze)
                    @continue(! in_array($freeze->status, $openFreezeStatuses, true))

                    @php($isRunning = $freeze->status === \App\Enums\FreezeStatus::Running)
                    @php($unfreezeErrors = $errors->getBag('unfreeze-'.$freeze->id))

                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-lg border border-rule/70 bg-paper/60 px-4 py-3 text-[15px]">
                        <x-status-badge :status="$freeze->status" />
                        <span class="tabular-nums text-pine/80"><span dir="ltr">{{ $freeze->starts_on->format('Y-m-d') }} – {{ $freeze->ends_on->format('Y-m-d') }}</span></span>
                        <span class="text-sm text-pine/60">{{ trans_choice(':count day|:count days', $freeze->days) }}</span>

                        <form method="POST" action="{{ route('freezes.unfreeze', $freeze) }}" data-confirm="{{ $isRunning ? __('Unfreeze this subscription?') : __('Cancel this freeze?') }}" data-confirm-button="{{ $isRunning ? __('Unfreeze') : __('Cancel freeze') }}" @unless ($isRunning) data-confirm-tone="danger" @endunless class="ms-auto">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button-quiet ui-button-sm">
                                <x-icon :name="$isRunning ? 'sun' : 'x'" class="h-4 w-4" />
                                {{ $isRunning ? __('Unfreeze') : __('Cancel freeze') }}
                            </button>
                        </form>
                    </div>

                    @if ($unfreezeErrors->any())
                        <x-input-error class="mt-2" :messages="$unfreezeErrors->all()" />
                    @endif
                @endforeach

                @if (array_key_exists($subscription->id, $freezeRefusals))
                    <h4 class="mt-6 flex items-center gap-2 text-sm font-semibold text-pine/80">
                        <x-icon name="snowflake" class="h-4 w-4 text-citrus-deep" />
                        {{ __('Freeze subscription') }}
                    </h4>

                    @if ($freezeRefusals[$subscription->id] === null)
                        <form method="POST" action="{{ route('subscriptions.freezes.store', $subscription) }}" class="mt-3 flex flex-wrap items-end gap-4">
                            @csrf

                            <div class="w-full sm:w-auto">
                                <label for="freeze_starts_on-{{ $subscription->id }}" class="ui-label">{{ __('From') }}</label>
                                <input id="freeze_starts_on-{{ $subscription->id }}" name="starts_on" type="date" class="ui-input" value="{{ $freezeErrors->any() ? old('starts_on', $todayDate) : $todayDate }}" min="{{ $todayDate }}" max="{{ $subscription->ends_on->format('Y-m-d') }}" required dir="ltr">
                            </div>

                            <div class="w-full sm:w-auto">
                                <label for="freeze_ends_on-{{ $subscription->id }}" class="ui-label">{{ __('To') }}</label>
                                <input id="freeze_ends_on-{{ $subscription->id }}" name="ends_on" type="date" class="ui-input" value="{{ $freezeErrors->any() ? old('ends_on') : '' }}" min="{{ $todayDate }}" max="{{ $subscription->ends_on->format('Y-m-d') }}" required dir="ltr">
                            </div>

                            <div class="w-full sm:w-64">
                                <label for="freeze_reason-{{ $subscription->id }}" class="ui-label">{{ __('Reason') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                                <textarea id="freeze_reason-{{ $subscription->id }}" name="reason" rows="1" maxlength="500" class="ui-textarea">{{ $freezeErrors->any() ? old('reason') : '' }}</textarea>
                            </div>

                            <button type="submit" class="ui-button">
                                <x-icon name="snowflake" class="h-[18px] w-[18px]" />
                                {{ __('Freeze') }}
                            </button>
                        </form>
                    @else
                        <p class="mt-2 flex items-start gap-2 text-[15px] text-pine/70">
                            <x-icon name="info" class="mt-1 h-4 w-4 text-pine/50" />
                            <span>{{ $freezeRefusals[$subscription->id] }}</span>
                        </p>
                    @endif
                @endif

                @if ($freezeErrors->any())
                    <x-input-error class="mt-3" :messages="$freezeErrors->all()" />
                @endif

                @if (array_key_exists($subscription->id, $renewalRefusals))
                    <h4 class="mt-6 flex items-center gap-2 text-sm font-semibold text-pine/80">
                        <x-icon name="refresh" class="h-4 w-4 text-citrus-deep" />
                        {{ __('Renew subscription') }}
                    </h4>

                    @if ($renewalRefusals[$subscription->id] === null)
                        <form method="POST" action="{{ route('subscriptions.renew', $subscription) }}" data-confirm="{{ __('Renew this subscription?') }}" data-confirm-button="{{ __('Renew') }}" class="mt-3">
                            @csrf

                            <button type="submit" class="ui-button">
                                <x-icon name="refresh" class="h-[18px] w-[18px]" />
                                {{ __('Renew') }}
                            </button>
                        </form>
                    @else
                        <p class="mt-2 flex items-start gap-2 text-[15px] text-pine/70">
                            <x-icon name="info" class="mt-1 h-4 w-4 text-pine/50" />
                            <span>{{ $renewalRefusals[$subscription->id] }}</span>
                        </p>
                    @endif
                @endif

                @if ($renewErrors->any())
                    <x-input-error class="mt-3" :messages="$renewErrors->all()" />
                @endif
            </div>
        @endforeach

        <div>
            <h3 class="flex items-center gap-2 px-5 pb-3 pt-5 text-sm font-semibold text-pine/75 sm:px-6">
                <x-icon name="history" class="h-4 w-4 text-pine/50" />
                {{ __('Freeze history') }}
            </h3>

            @if ($freezeHistory->isEmpty())
                <x-empty-state icon="snowflake" :title="__('No freezes yet.')" class="py-6!" />
            @else
                <div class="relative overflow-x-auto">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Plan') }}</th>
                                <th scope="col">{{ __('From') }}</th>
                                <th scope="col">{{ __('To') }}</th>
                                <th scope="col">{{ __('Days') }}</th>
                                <th scope="col">{{ __('Status') }}</th>
                                <th scope="col">{{ __('Reason') }}</th>
                                <th scope="col">{{ __('Frozen by') }}</th>
                                <th scope="col">{{ __('Unfrozen by') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($freezeHistory as $freeze)
                                <tr class="align-top">
                                    <td class="whitespace-nowrap font-medium text-pine">{{ $subscriptionsById->get($freeze->subscription_id)?->plan->name }}</td>
                                    <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $freeze->starts_on->format('Y-m-d') }}</span></td>
                                    <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $freeze->ends_on->format('Y-m-d') }}</span></td>
                                    <td class="whitespace-nowrap text-pine/80">{{ trans_choice(':count day|:count days', $freeze->days) }}</td>
                                    <td class="whitespace-nowrap"><x-status-badge :status="$freeze->status" /></td>
                                    <td class="text-pine/80"><p class="max-w-xs whitespace-pre-line">{{ $freeze->reason ?? '—' }}</p></td>
                                    <td class="whitespace-nowrap text-pine/80">{{ $freeze->performer?->name ?? '—' }}</td>
                                    <td class="whitespace-nowrap text-pine/80">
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
        </div>
    </div>
</x-card>
