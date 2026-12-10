<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Dashboard')" icon="dashboard" />
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <ul class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 sm:gap-4 lg:grid-cols-3">
            @foreach ([
                ['label' => __('Subscribers'), 'count' => $counts['subscribers'], 'url' => route('subscribers.index'), 'icon' => 'users', 'tile' => 'ui-badge-sky', 'bar' => 'bg-sky'],
                ['label' => trans_choice('Ending within :count day|Ending within :count days', \App\Services\SubscriptionService::NEAR_EXPIRY_DAYS, ['count' => \App\Services\SubscriptionService::NEAR_EXPIRY_DAYS]), 'count' => $counts['near_expiry'], 'url' => route('subscriptions.index', ['view' => 'near_expiry']), 'icon' => 'calendar-clock', 'tile' => 'ui-badge-rose', 'bar' => 'bg-rose'],
                ['label' => __('Pending payment'), 'count' => $counts['pending_payment'], 'url' => route('subscriptions.index', ['view' => 'pending_payment']), 'icon' => 'hourglass', 'tile' => 'ui-badge-citrus', 'bar' => 'bg-citrus'],
                ['label' => __('Active'), 'count' => $counts['active'], 'url' => route('subscriptions.index', ['view' => 'active']), 'icon' => 'circle-check', 'tile' => 'ui-badge-leaf', 'bar' => 'bg-leaf-bright'],
                ['label' => __('Frozen'), 'count' => $counts['frozen'], 'url' => route('subscriptions.index', ['view' => 'frozen']), 'icon' => 'snowflake', 'tile' => 'ui-badge-ice', 'bar' => 'bg-ice'],
                ['label' => __('Expired'), 'count' => $counts['expired'], 'url' => route('subscriptions.index', ['view' => 'expired']), 'icon' => 'calendar-x', 'tile' => 'ui-badge-stone', 'bar' => 'bg-stone'],
            ] as $card)
                <li>
                    {{-- Label and count come first in the link (the dashboard tests read them in that order); the tile and accent bar are placed with CSS. --}}
                    <a href="{{ $card['url'] }}" class="ui-card group relative flex h-full flex-col gap-2 p-5 pe-20 transition-colors hover:border-pine/60 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-pine focus-visible:ring-offset-2 focus-visible:ring-offset-paper sm:p-6 sm:pe-20">
                        <span class="text-[15px] text-pine/70">{{ $card['label'] }}</span>
                        <span class="text-3xl font-semibold tabular-nums text-pine"><span dir="ltr">{{ $card['count'] }}</span></span>
                        <span aria-hidden="true" class="ui-icon-tile {{ $card['tile'] }} absolute end-5 top-5 h-11 w-11 sm:end-6 sm:top-6"><x-icon :name="$card['icon']" class="h-[22px] w-[22px]" /></span>
                        <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 {{ $card['bar'] }}"></span>
                    </a>
                </li>
            @endforeach
        </ul>

        @if ($totals !== null)
            @can('view-payment-totals')
                <x-card :title="__('Payments')" icon="wallet" id="payments-heading" flush>
                    <form method="GET" action="{{ route('dashboard') }}" class="flex flex-col gap-4 border-b border-rule/70 px-5 py-5 sm:flex-row sm:items-start sm:px-6">
                        <div class="sm:w-48">
                            <label for="from" class="ui-label">{{ __('From') }}</label>
                            <input id="from" name="from" type="date" dir="ltr" class="ui-input" value="{{ old('from', $totals['from']->format('Y-m-d')) }}">
                            <x-input-error class="mt-2" :messages="$errors->get('from')" />
                        </div>

                        <div class="sm:w-48">
                            <label for="to" class="ui-label">{{ __('To') }}</label>
                            <input id="to" name="to" type="date" dir="ltr" class="ui-input" value="{{ old('to', $totals['to']->format('Y-m-d')) }}">
                            <x-input-error class="mt-2" :messages="$errors->get('to')" />
                        </div>

                        <div class="sm:pt-[1.625rem]">
                            <button type="submit" class="ui-button-quiet">
                                <x-icon name="filter" class="h-4 w-4" />
                                {{ __('Show') }}
                            </button>
                        </div>
                    </form>

                    <div class="grid gap-4 px-5 py-5 sm:grid-cols-2 sm:px-6">
                        <div class="rounded-lg border border-rule/70 bg-paper/50 p-5">
                            <p class="ui-meta-label"><x-icon name="receipt" class="h-4 w-4" />{{ __('Total received') }}</p>
                            <p class="mt-2 text-3xl font-semibold tabular-nums text-pine"><span dir="ltr">{{ $totals['total'] }} {{ config('app.currency') }}</span></p>
                            <p class="mt-1 text-[15px] text-pine/70">{{ trans_choice(':count payment|:count payments', $totals['count'], ['count' => $totals['count']]) }}</p>
                            <p class="mt-3 inline-flex flex-wrap items-center gap-1.5 text-[13px] text-pine/60">
                                <x-icon name="calendar" class="h-4 w-4" />
                                <span dir="ltr">{{ $totals['from']->format('Y-m-d') }}</span>
                                –
                                <span dir="ltr">{{ $totals['to']->format('Y-m-d') }}</span>
                            </p>
                        </div>

                        <div class="rounded-lg border border-rule/70 bg-paper/50 p-5">
                            <p class="ui-meta-label"><x-icon name="coins" class="h-4 w-4" />{{ __('Total still owed') }}</p>
                            <p class="mt-2">
                                <a href="{{ route('subscriptions.index', ['view' => 'balance']) }}" class="ui-link text-3xl font-semibold tabular-nums text-citrus-deep decoration-citrus/40 hover:decoration-citrus-deep"><span dir="ltr">{{ $totals['owed'] }} {{ config('app.currency') }}</span></a>
                            </p>
                        </div>
                    </div>

                    <div class="border-t border-rule/70">
                        <h3 class="flex items-center gap-2 px-5 pb-3 pt-5 text-[15px] font-semibold text-pine sm:px-6">
                            <x-icon name="credit-card" class="h-[18px] w-[18px] text-pine/60" />
                            {{ __('By payment method') }}
                        </h3>

                        <div class="relative overflow-x-auto">
                            <table class="ui-table">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('Method') }}</th>
                                        <th scope="col">{{ __('Amount') }}</th>
                                        <th scope="col">{{ __('Payments') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($totals['methods'] as $row)
                                        <tr>
                                            <td class="whitespace-nowrap">{{ $row['method']->label() }}</td>
                                            <td class="whitespace-nowrap tabular-nums"><span dir="ltr">{{ $row['total'] }} {{ config('app.currency') }}</span></td>
                                            <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $row['count'] }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <p class="flex items-start gap-2 border-t border-rule/70 px-5 py-4 text-[13px] text-pine/60 sm:px-6">
                        <x-icon name="info" class="mt-px h-4 w-4" />
                        {{ __('Confirmed payments only; voided payments are not counted.') }}
                    </p>
                </x-card>
            @endcan
        @endif
    </div>
</x-app-layout>
