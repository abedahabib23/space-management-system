<x-app-layout>
    <x-slot name="header">
        <h1 class="text-3xl font-semibold tracking-tight">{{ __('Dashboard') }}</h1>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-8 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <ul class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
            @foreach ([
                ['label' => __('Subscribers'), 'count' => $counts['subscribers'], 'url' => route('subscribers.index')],
                ['label' => trans_choice('Ending within :count day|Ending within :count days', \App\Services\SubscriptionService::NEAR_EXPIRY_DAYS, ['count' => \App\Services\SubscriptionService::NEAR_EXPIRY_DAYS]), 'count' => $counts['near_expiry'], 'url' => route('subscriptions.index', ['view' => 'near_expiry'])],
                ['label' => __('Pending payment'), 'count' => $counts['pending_payment'], 'url' => route('subscriptions.index', ['view' => 'pending_payment'])],
                ['label' => __('Active'), 'count' => $counts['active'], 'url' => route('subscriptions.index', ['view' => 'active'])],
                ['label' => __('Frozen'), 'count' => $counts['frozen'], 'url' => route('subscriptions.index', ['view' => 'frozen'])],
                ['label' => __('Expired'), 'count' => $counts['expired'], 'url' => route('subscriptions.index', ['view' => 'expired'])],
            ] as $card)
                <li>
                    <a href="{{ $card['url'] }}" class="ui-panel flex h-full flex-col gap-2 p-6 transition-colors hover:border-pine focus:outline-none focus-visible:ring-2 focus-visible:ring-pine focus-visible:ring-offset-2 focus-visible:ring-offset-paper">
                        <span class="text-[15px] text-pine/70">{{ $card['label'] }}</span>
                        <span class="text-3xl font-semibold tabular-nums text-pine"><span dir="ltr">{{ $card['count'] }}</span></span>
                    </a>
                </li>
            @endforeach
        </ul>

        @if ($totals !== null)
            @can('view-payment-totals')
                <section aria-labelledby="payments-heading" class="space-y-6">
                    <h2 id="payments-heading" class="text-lg font-semibold">{{ __('Payments') }}</h2>

                    <form method="GET" action="{{ route('dashboard') }}" class="flex flex-col gap-4 sm:flex-row sm:items-start">
                        <div class="sm:w-48">
                            <label for="from" class="ui-label">{{ __('From') }}</label>
                            <input id="from" name="from" type="date" dir="ltr" class="ui-input" value="{{ old('from', $totals['from']->format('Y-m-d')) }}">
                            <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('from')" />
                        </div>

                        <div class="sm:w-48">
                            <label for="to" class="ui-label">{{ __('To') }}</label>
                            <input id="to" name="to" type="date" dir="ltr" class="ui-input" value="{{ old('to', $totals['to']->format('Y-m-d')) }}">
                            <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('to')" />
                        </div>

                        <div class="sm:pt-7">
                            <button type="submit" class="ui-button-quiet">{{ __('Show') }}</button>
                        </div>
                    </form>

                    <div class="ui-panel divide-y divide-rule">
                        <div class="grid gap-6 p-6 sm:grid-cols-2 sm:px-8">
                            <div>
                                <p class="text-sm text-pine/60">{{ __('Total received') }}</p>
                                <p class="mt-1 text-3xl font-semibold tabular-nums"><span dir="ltr">{{ $totals['total'] }} {{ config('app.currency') }}</span></p>
                                <p class="mt-1 text-[15px] text-pine/70">{{ trans_choice(':count payment|:count payments', $totals['count'], ['count' => $totals['count']]) }}</p>
                                <p class="mt-2 text-sm text-pine/60">
                                    <span dir="ltr">{{ $totals['from']->format('Y-m-d') }}</span>
                                    –
                                    <span dir="ltr">{{ $totals['to']->format('Y-m-d') }}</span>
                                </p>
                            </div>

                            <div>
                                <p class="text-sm text-pine/60">{{ __('Total still owed') }}</p>
                                <p class="mt-1">
                                    <a href="{{ route('subscriptions.index', ['view' => 'balance']) }}" class="ui-link text-3xl font-semibold tabular-nums"><span dir="ltr">{{ $totals['owed'] }} {{ config('app.currency') }}</span></a>
                                </p>
                            </div>
                        </div>

                        <div>
                            <h3 class="px-6 pt-6 text-[15px] font-semibold sm:px-8">{{ __('By payment method') }}</h3>

                            <div class="relative overflow-x-auto">
                                <table class="min-w-full text-[15px]">
                                    <thead>
                                        <tr class="text-start text-sm text-pine/60">
                                            <th scope="col" class="px-6 py-3 text-start font-medium sm:ps-8">{{ __('Method') }}</th>
                                            <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Amount') }}</th>
                                            <th scope="col" class="px-6 py-3 text-start font-medium sm:pe-8">{{ __('Payments') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($totals['methods'] as $row)
                                            <tr class="border-t border-rule">
                                                <td class="whitespace-nowrap px-6 py-3.5 sm:ps-8">{{ $row['method']->label() }}</td>
                                                <td class="whitespace-nowrap px-6 py-3.5 tabular-nums"><span dir="ltr">{{ $row['total'] }} {{ config('app.currency') }}</span></td>
                                                <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80 sm:pe-8"><span dir="ltr">{{ $row['count'] }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <p class="px-6 py-4 text-sm text-pine/60 sm:px-8">{{ __('Confirmed payments only; voided payments are not counted.') }}</p>
                    </div>
                </section>
            @endcan
        @endif
    </div>
</x-app-layout>
