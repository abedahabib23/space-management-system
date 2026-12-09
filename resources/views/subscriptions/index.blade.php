<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="text-3xl font-semibold tracking-tight">{{ __('Subscriptions') }}</h1>
            <p class="mt-1 text-[15px] text-pine/70">
                {{ trans_choice(':count subscription|:count subscriptions', $subscriptions->total(), ['count' => $subscriptions->total()]) }}
            </p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <nav aria-label="{{ __('Subscriptions') }}" class="flex flex-wrap gap-x-6 gap-y-2 border-b border-rule">
            @php($nearExpiryDays = \App\Services\SubscriptionService::NEAR_EXPIRY_DAYS)
            @foreach (['near_expiry' => trans_choice('Ending within :count day|Ending within :count days', $nearExpiryDays, ['count' => $nearExpiryDays]), 'pending_payment' => __('Pending payment'), 'active' => __('Active'), 'frozen' => __('Frozen'), 'expired' => __('Expired'), 'balance' => __('Has remaining balance')] as $tab => $label)
                <a href="{{ route('subscriptions.index', ['view' => $tab]) }}"
                   @if ($view === $tab) aria-current="page" @endif
                   @class([
                       '-mb-px rounded-sm border-b-2 pb-3 text-[15px] focus:outline-none focus-visible:ring-2 focus-visible:ring-pine',
                       'border-tape font-semibold text-pine' => $view === $tab,
                       'border-transparent text-pine/70 hover:text-pine' => $view !== $tab,
                   ])>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="ui-panel overflow-hidden">
            @if ($subscriptions->total() === 0)
                <div class="px-6 py-12">
                    <p class="text-[15px] text-pine">
                        @if ($view === 'pending_payment')
                            {{ __('No subscriptions are awaiting payment.') }}
                        @elseif ($view === 'active')
                            {{ __('No active subscriptions.') }}
                        @elseif ($view === 'frozen')
                            {{ __('No frozen subscriptions.') }}
                        @elseif ($view === 'expired')
                            {{ __('No expired subscriptions.') }}
                        @elseif ($view === 'balance')
                            {{ __('No subscriptions have a remaining balance.') }}
                        @else
                            {{ trans_choice('No subscriptions end in the next :count day.|No subscriptions end in the next :count days.', $nearExpiryDays, ['count' => $nearExpiryDays]) }}
                        @endif
                    </p>
                </div>
            @else
                <div class="relative overflow-x-auto">
                    <table class="min-w-full text-[15px]">
                        <thead>
                            <tr class="text-start text-sm text-pine/60">
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Subscriber') }}</th>
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Phone') }}</th>
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Plan') }}</th>
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Start date') }}</th>
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('End date') }}</th>
                                @if ($view === 'balance')
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Price') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Paid') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Remaining') }}</th>
                                @endif
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($subscriptions as $subscription)
                                <tr class="border-t border-rule">
                                    <td class="whitespace-nowrap px-6 py-3.5">
                                        <a href="{{ route('subscribers.show', $subscription->subscriber_id) }}" class="rounded-sm font-semibold text-pine hover:underline hover:underline-offset-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-pine">{{ $subscription->subscriber->full_name }}</a>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->subscriber->phone }}</span></td>
                                    <td class="whitespace-nowrap px-6 py-3.5 text-pine/80">{{ $subscription->plan->name }}</td>
                                    <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->starts_on->format('Y-m-d') }}</span></td>
                                    <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->ends_on->format('Y-m-d') }}</span></td>
                                    @if ($view === 'balance')
                                        <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->price_snapshot }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->paidAmount() }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap px-6 py-3.5 font-medium tabular-nums"><span dir="ltr">{{ $subscription->remainingAmount() }} {{ config('app.currency') }}</span></td>
                                    @endif
                                    <td class="whitespace-nowrap px-6 py-3.5 text-sm">{{ $subscription->status->label() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($subscriptions->hasPages())
                    <div class="border-t border-rule px-6 py-4">
                        {{ $subscriptions->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
