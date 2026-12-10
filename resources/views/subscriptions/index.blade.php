<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Subscriptions')" icon="calendar-check">
            {{ trans_choice(':count subscription|:count subscriptions', $subscriptions->total(), ['count' => $subscriptions->total()]) }}
        </x-page-header>
    </x-slot>

    @php
        $nearExpiryDays = \App\Services\SubscriptionService::NEAR_EXPIRY_DAYS;
        $tabs = [
            'near_expiry' => ['calendar-clock', trans_choice('Ending within :count day|Ending within :count days', $nearExpiryDays, ['count' => $nearExpiryDays])],
            'pending_payment' => ['hourglass', __('Pending payment')],
            'active' => ['circle-check', __('Active')],
            'frozen' => ['snowflake', __('Frozen')],
            'expired' => ['calendar-x', __('Expired')],
            'balance' => ['wallet', __('Has remaining balance')],
        ];
        $emptyTitle = match ($view) {
            'pending_payment' => __('No subscriptions are awaiting payment.'),
            'active' => __('No active subscriptions.'),
            'frozen' => __('No frozen subscriptions.'),
            'expired' => __('No expired subscriptions.'),
            'balance' => __('No subscriptions have a remaining balance.'),
            default => trans_choice('No subscriptions end in the next :count day.|No subscriptions end in the next :count days.', $nearExpiryDays, ['count' => $nearExpiryDays]),
        };
    @endphp

    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <nav aria-label="{{ __('Subscriptions') }}" class="ui-card grid grid-cols-2 gap-1 p-1.5 sm:grid-cols-3 lg:flex lg:flex-wrap">
            @foreach ($tabs as $tab => [$tabIcon, $label])
                <a href="{{ route('subscriptions.index', ['view' => $tab]) }}"
                   @if ($view === $tab) aria-current="page" @endif
                   @class([
                       'flex min-h-10 items-center gap-2 rounded-lg px-3 py-2 text-sm transition-colors focus:outline-hidden focus-visible:ring-2 focus-visible:ring-pine lg:flex-1 lg:justify-center lg:whitespace-nowrap',
                       'bg-pine font-semibold text-white' => $view === $tab,
                       'font-medium text-pine/70 hover:bg-paper hover:text-pine' => $view !== $tab,
                   ])>
                    <x-icon :name="$tabIcon" :class="$view === $tab ? 'h-4 w-4 shrink-0 text-citrus' : 'h-4 w-4 shrink-0'" />
                    <span>{{ $label }}</span>
                </a>
            @endforeach
        </nav>

        <div class="ui-card">
            @if ($subscriptions->total() === 0)
                <x-empty-state :icon="$tabs[$view][0] ?? 'inbox'" :title="$emptyTitle">
                    <a href="{{ route('subscribers.index') }}" class="ui-button-quiet ui-button-sm">
                        <x-icon name="users" class="h-4 w-4" />
                        {{ __('Subscribers') }}
                    </a>
                </x-empty-state>
            @else
                {{-- relative: keeps the absolutely positioned sr-only labels inside the scroll area on small screens. --}}
                <div class="relative overflow-x-auto">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Subscriber') }}</th>
                                <th scope="col">{{ __('Plan') }}</th>
                                <th scope="col">{{ __('Start date') }}</th>
                                <th scope="col">{{ __('End date') }}</th>
                                @if ($view === 'balance')
                                    <th scope="col">{{ __('Price') }}</th>
                                    <th scope="col">{{ __('Paid') }}</th>
                                    <th scope="col">{{ __('Remaining') }}</th>
                                @endif
                                <th scope="col">{{ __('Status') }}</th>
                                <th scope="col" class="text-end!"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($subscriptions as $subscription)
                                <tr>
                                    <td class="whitespace-nowrap">
                                        <span class="flex items-center gap-3">
                                            <span aria-hidden="true" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-paper text-sm font-semibold text-pine/70">{{ mb_substr(trim($subscription->subscriber->full_name), 0, 1) }}</span>
                                            <span class="min-w-0">
                                                <a href="{{ route('subscribers.show', $subscription->subscriber_id) }}" class="rounded-sm font-semibold text-pine hover:underline hover:underline-offset-4 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-pine">{{ $subscription->subscriber->full_name }}</a>
                                                <span class="mt-0.5 flex items-center gap-1 text-[13px] tabular-nums text-pine/60">
                                                    <x-icon name="phone" class="h-3.5 w-3.5" />
                                                    <span class="sr-only">{{ __('Phone') }}</span>
                                                    <span dir="ltr">{{ $subscription->subscriber->phone }}</span>
                                                </span>
                                            </span>
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap text-pine/80">
                                        <span class="inline-flex items-center gap-1.5">
                                            @if ($subscription->isHourly())
                                                <x-icon name="clock" class="h-4 w-4 text-pine/50" />
                                            @endif
                                            {{ $subscription->plan->name }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ trim($subscription->starts_on->format('Y-m-d').' '.$subscription->timeRange()) }}</span></td>
                                    <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->ends_on->format('Y-m-d') }}</span></td>
                                    @if ($view === 'balance')
                                        <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->price_snapshot }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->paidAmount() }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap font-semibold tabular-nums text-citrus-deep"><span dir="ltr">{{ $subscription->remainingAmount() }} {{ config('app.currency') }}</span></td>
                                    @endif
                                    <td class="whitespace-nowrap"><x-status-badge :status="$subscription->status" /></td>
                                    <td class="whitespace-nowrap text-end">
                                        <a href="{{ route('subscribers.show', $subscription->subscriber_id) }}" class="ui-icon-button" title="{{ __('View') }}">
                                            <x-icon name="eye" class="h-[18px] w-[18px]" />
                                            <span class="sr-only">{{ __('View') }} {{ $subscription->subscriber->full_name }}</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($subscriptions->hasPages())
                    <div class="border-t border-rule/70 px-5 py-4 sm:px-6">
                        {{ $subscriptions->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
