<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$subscriber->full_name" icon="user" :back="route('subscribers.index')" :back-label="__('Subscribers')">
            <x-status-badge :status="$subscriber->is_active" />

            <x-slot name="actions">
                @if ($canAddSubscription)
                    <button type="button" class="ui-button" x-data x-on:click="$dispatch('open-subscription-form')">
                        <x-icon name="plus" class="h-[18px] w-[18px]" />
                        {{ __('Add subscription') }}
                    </button>
                @endif

                <button type="button" class="ui-button-quiet" x-data x-on:click="$dispatch('open-subscriber-form', { id: {{ $subscriber->id }} })">
                    <x-icon name="pencil" class="h-[18px] w-[18px]" />
                    {{ __('Edit') }}
                </button>

                @can('toggle-subscriber')
                    @if ($subscriber->is_active)
                        <form method="POST" action="{{ route('subscribers.deactivate', $subscriber) }}" data-confirm="{{ __('Deactivate this subscriber?') }}" data-confirm-button="{{ __('Deactivate') }}" data-confirm-tone="danger">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button-danger">
                                <x-icon name="power" class="h-[18px] w-[18px]" />
                                {{ __('Deactivate') }}
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('subscribers.activate', $subscriber) }}" data-confirm="{{ __('Activate this subscriber?') }}" data-confirm-button="{{ __('Activate') }}">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button-quiet">
                                <x-icon name="user-check" class="h-[18px] w-[18px]" />
                                {{ __('Activate') }}
                            </button>
                        </form>
                    @endif

                    @if ($deleteRefusal === null)
                        <form method="POST" action="{{ route('subscribers.destroy', $subscriber) }}" data-confirm="{{ __('Delete this subscriber? Their history is kept and an Admin can restore them.') }}" data-confirm-button="{{ __('Delete') }}" data-confirm-tone="danger">
                            @csrf
                            @method('DELETE')

                            <button type="submit" class="ui-button-danger">
                                <x-icon name="trash" class="h-[18px] w-[18px]" />
                                {{ __('Delete') }}
                            </button>
                        </form>
                    @else
                        <p class="flex max-w-sm items-start gap-2 text-sm text-pine/70">
                            <x-icon name="info" class="mt-0.5 h-4 w-4 text-pine/50" />
                            <span>{{ $deleteRefusal }}</span>
                        </p>
                    @endif
                @endcan
            </x-slot>
        </x-page-header>

        @if ($errors->has('subscriber'))
            <x-input-error class="mt-3" :messages="$errors->get('subscriber')" />
        @endif
    </x-slot>

    @php
        [$currentSubscriptions, $pastSubscriptions] = $subscriber->subscriptions->partition(fn ($subscription) => $subscription->status->isCurrent());
        $subscriptionGroups = array_filter([__('Current subscriptions') => $currentSubscriptions, __('Past subscriptions') => $pastSubscriptions], fn ($group) => $group->isNotEmpty());
        $subscriptionsById = $subscriber->subscriptions->keyBy('id');
    @endphp

    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <x-card :title="__('Contact details')" icon="user">
            <dl class="grid grid-cols-1 gap-x-10 gap-y-5 text-[15px] sm:grid-cols-3">
                <div>
                    <dt class="ui-meta-label">
                        <x-icon name="phone" class="h-4 w-4" />
                        {{ __('Phone') }}
                    </dt>
                    <dd class="mt-1.5 font-medium tabular-nums text-pine"><span dir="ltr">{{ $subscriber->phone }}</span></dd>
                </div>

                <div class="sm:col-span-2">
                    <dt class="ui-meta-label">
                        <x-icon name="mail" class="h-4 w-4" />
                        {{ __('Email') }}
                    </dt>
                    <dd class="mt-1.5 break-all font-medium text-pine">{{ $subscriber->email ?? '—' }}</dd>
                </div>

                <div class="sm:col-span-3">
                    <dt class="ui-meta-label">
                        <x-icon name="note" class="h-4 w-4" />
                        {{ __('Notes') }}
                    </dt>
                    <dd class="mt-1.5 max-w-prose whitespace-pre-line break-words text-pine/85">{{ $subscriber->notes ?? '—' }}</dd>
                </div>
            </dl>
        </x-card>

        <x-card :title="__('Subscriptions')" icon="calendar-check" id="subscriptions-heading" flush>
            @if (! $canAddSubscription && $subscriber->is_active)
                <p class="flex items-start gap-2 border-b border-rule/70 px-5 py-3.5 text-sm text-pine/70 sm:px-6">
                    <x-icon name="info" class="mt-0.5 h-4 w-4 text-pine/50" />
                    <span>{{ $addRefusal }}</span>
                </p>
            @endif

            @if ($errors->has('subscription'))
                <div class="border-b border-rule/70 px-5 py-3.5 sm:px-6">
                    <x-input-error class="text-red-700!" :messages="$errors->get('subscription')" />
                </div>
            @endif

            @if ($subscriber->subscriptions->isEmpty())
                <x-empty-state icon="calendar" :title="__('No subscriptions yet.')">
                    @if ($canAddSubscription)
                        <button type="button" class="ui-button ui-button-sm" x-data x-on:click="$dispatch('open-subscription-form')">
                            <x-icon name="plus" class="h-4 w-4" />
                            {{ __('Add subscription') }}
                        </button>
                    @endif
                </x-empty-state>
            @else
                @foreach ($subscriptionGroups as $groupTitle => $subscriptions)
                    <h3 @class(['px-5 pb-3 pt-5 text-sm font-semibold text-pine/75 sm:px-6', 'border-t border-rule/70' => ! $loop->first])>{{ $groupTitle }}</h3>

                    {{-- relative: keeps the absolutely positioned sr-only labels inside the scroll area on small screens. --}}
                    <div class="relative overflow-x-auto">
                        <table class="ui-table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Plan') }}</th>
                                    <th scope="col">{{ __('Start date') }}</th>
                                    <th scope="col">{{ __('End date') }}</th>
                                    <th scope="col">{{ __('Price') }}</th>
                                    <th scope="col">{{ __('Paid') }}</th>
                                    <th scope="col">{{ __('Remaining') }}</th>
                                    <th scope="col">{{ __('Status') }}</th>
                                    <th scope="col" class="text-end!"><span class="sr-only">{{ __('Actions') }}</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($subscriptions as $subscription)
                                    <tr>
                                        <td class="whitespace-nowrap font-semibold text-pine">
                                            {{ $subscription->plan->name }}

                                            @if ($subscription->previous_subscription_id && $subscriptionsById->has($subscription->previous_subscription_id))
                                                <p class="mt-1 flex items-center gap-1.5 text-[13px] font-normal text-pine/60">
                                                    <x-icon name="refresh" class="h-3.5 w-3.5" />
                                                    <span>
                                                        {{ __('Renewal of the period ending') }}
                                                        <span dir="ltr" class="tabular-nums">{{ $subscriptionsById->get($subscription->previous_subscription_id)->ends_on->format('Y-m-d') }}</span>
                                                    </span>
                                                </p>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ trim($subscription->starts_on->format('Y-m-d').' '.$subscription->timeRange()) }}</span></td>
                                        <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->ends_on->format('Y-m-d') }}</span></td>
                                        <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->price_snapshot }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $subscription->paidAmount() }} {{ config('app.currency') }}</span></td>
                                        <td class="whitespace-nowrap font-semibold tabular-nums text-pine">
                                            @if ($subscription->status === \App\Enums\SubscriptionStatus::Cancelled)
                                                <span class="font-normal text-pine/50">—</span>
                                            @else
                                                <span dir="ltr">{{ $subscription->remainingAmount() }} {{ config('app.currency') }}</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap"><x-status-badge :status="$subscription->status" /></td>
                                        <td class="whitespace-nowrap text-end">
                                            @if ($subscription->status->isCancellable())
                                                @can('cancel-subscription')
                                                    <form method="POST" action="{{ route('subscriptions.cancel', $subscription) }}" data-confirm="{{ __('Cancel this subscription?') }}" data-confirm-button="{{ __('Cancel subscription') }}" data-confirm-tone="danger">
                                                        @csrf
                                                        @method('PATCH')

                                                        <button type="submit" class="ui-button-danger ui-button-sm">
                                                            <x-icon name="ban" class="h-4 w-4" />
                                                            {{ __('Cancel subscription') }}<span class="sr-only"> {{ $subscription->plan->name }}</span>
                                                        </button>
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
            @endif
        </x-card>

        @include('subscribers.partials.freezes')

        @include('subscribers.partials.payments')
    </div>
    <livewire:subscriber-form />
    <livewire:subscription-form :subscriber-id="$subscriber->id" />
</x-app-layout>
