<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('subscribers.index') }}" class="ui-link">{{ __('Subscribers') }}</a>

        <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">{{ $subscriber->full_name }}</h1>
                <p class="mt-2 inline-flex items-center gap-2 text-[15px] text-pine/80">
                    <span @class(['ui-desk', 'ui-desk-on' => $subscriber->is_active]) aria-hidden="true"></span>
                    {{ $subscriber->is_active ? __('Active') : __('Inactive') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('subscribers.edit', $subscriber) }}" class="ui-button-quiet">{{ __('Edit') }}</a>

                @can('toggle-subscriber')
                    @if ($subscriber->is_active)
                        <form method="POST" action="{{ route('subscribers.deactivate', $subscriber) }}" onsubmit="return confirm(@js(__('Deactivate this subscriber?')))">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button-danger">{{ __('Deactivate') }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('subscribers.activate', $subscriber) }}" onsubmit="return confirm(@js(__('Activate this subscriber?')))">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button">{{ __('Activate') }}</button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <div class="ui-panel p-6 sm:p-8">
            <dl class="grid grid-cols-1 gap-x-10 gap-y-6 text-[15px] sm:grid-cols-3">
                <div>
                    <dt class="text-sm text-pine/60">{{ __('Phone') }}</dt>
                    <dd class="mt-1 font-medium tabular-nums"><span dir="ltr">{{ $subscriber->phone }}</span></dd>
                </div>

                <div class="sm:col-span-2">
                    <dt class="text-sm text-pine/60">{{ __('Email') }}</dt>
                    <dd class="mt-1 font-medium">{{ $subscriber->email ?? '—' }}</dd>
                </div>

                <div class="sm:col-span-3">
                    <dt class="text-sm text-pine/60">{{ __('Notes') }}</dt>
                    <dd class="mt-1 max-w-prose whitespace-pre-line">{{ $subscriber->notes ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        @php
            [$currentSubscriptions, $pastSubscriptions] = $subscriber->subscriptions->partition(fn ($subscription) => $subscription->status->isCurrent());
            $subscriptionGroups = [__('Current subscriptions') => $currentSubscriptions, __('Past subscriptions') => $pastSubscriptions];
            $subscriptionsById = $subscriber->subscriptions->keyBy('id');
        @endphp

        <section aria-labelledby="subscriptions-heading" class="ui-panel">
            <div class="flex flex-wrap items-center justify-between gap-4 p-6 sm:px-8">
                <h2 id="subscriptions-heading" class="text-lg font-semibold">{{ __('Subscriptions') }}</h2>

                @if ($canAddSubscription)
                    <a href="{{ route('subscribers.subscriptions.create', $subscriber) }}" class="ui-button">{{ __('Add subscription') }}</a>
                @elseif ($subscriber->is_active)
                    <p class="max-w-sm text-sm text-pine/70">{{ $addRefusal }}</p>
                @endif
            </div>

            @if ($errors->has('subscription'))
                <div class="px-6 pb-4 sm:px-8">
                    <x-input-error class="text-red-700!" :messages="$errors->get('subscription')" />
                </div>
            @endif

            @if ($subscriber->subscriptions->isEmpty())
                <p class="px-6 pb-6 text-[15px] text-pine/70 sm:px-8 sm:pb-8">{{ __('No subscriptions yet.') }}</p>
            @else
                @foreach ($subscriptionGroups as $groupTitle => $subscriptions)
                    @continue($subscriptions->isEmpty())

                    <h3 class="border-t border-rule px-6 pb-2 pt-5 text-sm font-semibold text-pine/80 sm:px-8">{{ $groupTitle }}</h3>

                    <div class="relative overflow-x-auto">
                        <table class="min-w-full text-[15px]">
                            <thead>
                                <tr class="text-start text-sm text-pine/60">
                                    <th scope="col" class="px-6 py-3 text-start font-medium sm:ps-8">{{ __('Plan') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Start date') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('End date') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Price') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Paid') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Remaining') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Hours left') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Status') }}</th>
                                    <th scope="col" class="px-6 py-3 text-end font-medium sm:pe-8"><span class="sr-only">{{ __('Actions') }}</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($subscriptions as $subscription)
                                    <tr class="border-t border-rule">
                                        <td class="whitespace-nowrap px-6 py-3.5 font-medium sm:ps-8">
                                            {{ $subscription->plan->name }}

                                            @if ($subscription->previous_subscription_id && $subscriptionsById->has($subscription->previous_subscription_id))
                                                <p class="mt-0.5 text-sm font-normal text-pine/60">
                                                    {{ __('Renewal of the period ending') }}
                                                    <span dir="ltr" class="tabular-nums">{{ $subscriptionsById->get($subscription->previous_subscription_id)->ends_on->format('Y-m-d') }}</span>
                                                </p>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->starts_on->format('Y-m-d') }}</span></td>
                                        <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->ends_on->format('Y-m-d') }}</span></td>
                                        <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->price_snapshot }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->paidAmount() }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80">
                                            @if ($subscription->status === \App\Enums\SubscriptionStatus::Cancelled)
                                                —
                                            @else
                                                <span dir="ltr">{{ $subscription->remainingAmount() }} {{ config('app.currency') }}</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-3.5 text-pine/80">
                                            @if ($subscription->isHourBundle())
                                                <x-duration :minutes="$subscription->remainingMinutes()" /> <span class="text-sm text-pine/60">/ <x-duration :minutes="$subscription->included_minutes_snapshot" /></span>
                                            @else
                                                <span class="text-sm text-pine/60">{{ __('Unlimited') }}</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-3.5 text-sm">{{ $subscription->status->label() }}</td>
                                        <td class="whitespace-nowrap px-6 py-2.5 text-end sm:pe-8">
                                            @if ($subscription->status->isCancellable())
                                                @can('cancel-subscription')
                                                    <form method="POST" action="{{ route('subscriptions.cancel', $subscription) }}" onsubmit="return confirm(@js(__('Cancel this subscription?')))">
                                                        @csrf
                                                        @method('PATCH')

                                                        <button type="submit" class="ui-button-danger">{{ __('Cancel subscription') }}</button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach

                <div class="pb-2"></div>
            @endif
        </section>

        @include('subscribers.partials.freezes')

        @if ($hourBundle)
            @include('subscribers.partials.hours-usage', ['subscription' => $hourBundle])
        @endif

        @include('subscribers.partials.payments')
    </div>
</x-app-layout>
