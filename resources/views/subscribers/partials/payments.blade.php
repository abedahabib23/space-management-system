{{-- Manual payments: one form over the whole balance (oldest subscriptions first), a form per
     subscription that still has something owed, and the payment history. --}}
{{-- A refusal whose form is no longer drawn (paid in full or voided meanwhile by someone else)
     is shown at the top of the section, so it never disappears silently.
     A single PHP block on purpose: see GOTCHA-005. --}}
@php
    $payableSubscriptions = $subscriber->subscriptions->filter(fn ($subscription) => $subscription->canReceivePayment());
    $showCollect = bccomp($totalRemaining, '0', 2) > 0;
    $collectErrors = $errors->getBag('collect-payment');
    $drawnBags = $payableSubscriptions->toBase()->map(fn ($subscription) => 'payment-'.$subscription->id)
        ->merge($payments->toBase()->reject(fn ($payment) => $payment->status === \App\Enums\PaymentStatus::Voided)->map(fn ($payment) => 'void-'.$payment->id))
        ->push('default')
        ->when($showCollect, fn ($bags) => $bags->push('collect-payment'))
        ->all();
    $orphanErrors = collect($errors->getBags())
        ->filter(fn ($bag, $name) => (str_starts_with($name, 'payment-') || str_starts_with($name, 'void-') || $name === 'collect-payment') && ! in_array($name, $drawnBags, true))
        ->flatMap(fn ($bag) => $bag->all())
        ->all();
    $methodIcon = fn (\App\Enums\PaymentMethod $method) => match ($method) {
        \App\Enums\PaymentMethod::Cash => 'banknote',
        \App\Enums\PaymentMethod::BankTransfer => 'receipt',
        \App\Enums\PaymentMethod::Card => 'credit-card',
    };
@endphp

<x-card :title="__('Payments')" icon="wallet" id="payments-heading" flush>
    <x-slot name="actions">
        <p class="flex items-baseline gap-2">
            <span class="text-sm text-pine/60">{{ __('Remaining balance') }}</span>
            <span @class(['text-2xl font-semibold tabular-nums', 'text-citrus-deep' => $showCollect, 'text-pine' => ! $showCollect])><span dir="ltr">{{ $totalRemaining }} {{ config('app.currency') }}</span></span>
        </p>
    </x-slot>

    <div class="divide-y divide-rule/70">
        @if ($orphanErrors !== [])
            <div class="px-5 py-4 sm:px-6">
                <x-input-error class="text-red-700!" :messages="$orphanErrors" />
            </div>
        @endif

        @if ($showCollect)
            <div class="bg-citrus-soft/40 px-5 py-5 sm:px-6">
                <h3 class="flex items-center gap-2 text-[15px] font-semibold text-pine">
                    <x-icon name="coins" class="h-[18px] w-[18px] text-citrus-deep" />
                    {{ __('Collect payment') }}
                </h3>
                <p class="mt-1 text-sm text-pine/65">{{ __('Pays the oldest subscriptions first.') }}</p>

                <form method="POST" action="{{ route('subscribers.payments.collect', $subscriber) }}" class="mt-4 flex flex-wrap items-end gap-4">
                    @csrf
                    <input type="hidden" name="form_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <div class="w-full sm:w-36">
                        <label for="collect-amount" class="ui-label">{{ __('Amount') }} ({{ config('app.currency') }})</label>
                        <input id="collect-amount" name="amount" type="number" step="0.01" min="0.01" max="{{ $totalRemaining }}" inputmode="decimal" class="ui-input tabular-nums" value="{{ $collectErrors->any() ? old('amount', $totalRemaining) : $totalRemaining }}" required dir="ltr">
                    </div>

                    <div class="w-full sm:w-auto">
                        <label for="collect-paid_on" class="ui-label">{{ __('Date') }}</label>
                        <input id="collect-paid_on" name="paid_on" type="date" class="ui-input" value="{{ $collectErrors->any() ? old('paid_on', today()->format('Y-m-d')) : today()->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" required dir="ltr">
                    </div>

                    <div class="w-full sm:w-auto">
                        <label for="collect-method" class="ui-label">{{ __('Method') }}</label>
                        <select id="collect-method" name="method" class="ui-select" required>
                            @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                <option value="{{ $method->value }}" @selected($collectErrors->any() && old('method') === $method->value)>{{ $method->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="w-full sm:w-48">
                        <label for="collect-reference" class="ui-label">{{ __('Reference') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                        <input id="collect-reference" name="reference" type="text" maxlength="100" class="ui-input" value="{{ $collectErrors->any() ? old('reference') : '' }}">
                    </div>

                    <button type="submit" class="ui-button">
                        <x-icon name="coins" class="h-[18px] w-[18px]" />
                        {{ __('Collect payment') }}
                    </button>
                </form>

                @if ($collectErrors->any())
                    <x-input-error class="mt-3" :messages="$collectErrors->all()" />
                @endif
            </div>
        @endif

        @foreach ($payableSubscriptions as $subscription)
            @php($paymentErrors = $errors->getBag('payment-'.$subscription->id))
            @php($remaining = $subscription->remainingAmount())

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

                    <p class="flex items-baseline gap-2">
                        <span class="text-sm text-pine/60">{{ __('Remaining') }}</span>
                        <span class="text-lg font-semibold tabular-nums text-pine"><span dir="ltr">{{ $remaining }} {{ config('app.currency') }}</span></span>
                    </p>
                </div>

                <form method="POST" action="{{ route('subscriptions.payments.store', $subscription) }}" class="mt-4 flex flex-wrap items-end gap-4">
                    @csrf
                    <input type="hidden" name="form_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                    <div class="w-full sm:w-36">
                        <label for="amount-{{ $subscription->id }}" class="ui-label">{{ __('Amount') }} ({{ config('app.currency') }})</label>
                        <input id="amount-{{ $subscription->id }}" name="amount" type="number" step="0.01" min="0.01" max="{{ $remaining }}" inputmode="decimal" class="ui-input tabular-nums" value="{{ $paymentErrors->any() ? old('amount', $remaining) : $remaining }}" required dir="ltr">
                    </div>

                    <div class="w-full sm:w-auto">
                        <label for="paid_on-{{ $subscription->id }}" class="ui-label">{{ __('Date') }}</label>
                        <input id="paid_on-{{ $subscription->id }}" name="paid_on" type="date" class="ui-input" value="{{ $paymentErrors->any() ? old('paid_on', today()->format('Y-m-d')) : today()->format('Y-m-d') }}" min="{{ $subscription->created_at->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" required dir="ltr">
                    </div>

                    <div class="w-full sm:w-auto">
                        @php($selectedMethod = $paymentErrors->any() ? old('method') : null)
                        <label for="method-{{ $subscription->id }}" class="ui-label">{{ __('Method') }}</label>
                        <select id="method-{{ $subscription->id }}" name="method" class="ui-select" required>
                            @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                <option value="{{ $method->value }}" @selected($selectedMethod === $method->value)>{{ $method->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="w-full sm:w-48">
                        <label for="reference-{{ $subscription->id }}" class="ui-label">{{ __('Reference') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                        <input id="reference-{{ $subscription->id }}" name="reference" type="text" maxlength="100" class="ui-input" value="{{ $paymentErrors->any() ? old('reference') : '' }}">
                    </div>

                    <button type="submit" class="ui-button-quiet">
                        <x-icon name="plus" class="h-[18px] w-[18px]" />
                        {{ __('Record payment') }}
                    </button>
                </form>

                @if ($paymentErrors->any())
                    <x-input-error class="mt-3" :messages="$paymentErrors->all()" />
                @endif
            </div>
        @endforeach

        <div>
            <h3 class="flex items-center gap-2 px-5 pb-3 pt-5 text-sm font-semibold text-pine/75 sm:px-6">
                <x-icon name="history" class="h-4 w-4 text-pine/50" />
                {{ __('Payment history') }}
            </h3>

            @if ($payments->isEmpty())
                <x-empty-state icon="receipt" :title="__('No payments yet.')" class="pt-4!" />
            @else
                <div class="relative overflow-x-auto">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Date') }}</th>
                                <th scope="col">{{ __('Plan') }}</th>
                                <th scope="col">{{ __('Amount') }}</th>
                                <th scope="col">{{ __('Method') }}</th>
                                <th scope="col">{{ __('Reference') }}</th>
                                <th scope="col">{{ __('Recorded by') }}</th>
                                <th scope="col">{{ __('Status') }}</th>
                                <th scope="col" class="text-end!"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($payments as $payment)
                                @php($isVoided = $payment->status === \App\Enums\PaymentStatus::Voided)

                                <tr class="align-top">
                                    <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $payment->paid_on->format('Y-m-d') }}</span></td>
                                    <td class="whitespace-nowrap text-pine/80">{{ $payment->subscription->plan->name }}</td>
                                    <td @class(['whitespace-nowrap font-semibold tabular-nums', 'text-pine' => ! $isVoided, 'text-pine/50 line-through' => $isVoided])><span dir="ltr">{{ $payment->amount }} {{ config('app.currency') }}</span></td>
                                    <td class="whitespace-nowrap text-pine/80">
                                        <span class="inline-flex items-center gap-1.5">
                                            <x-icon :name="$methodIcon($payment->method)" class="h-4 w-4 text-pine/50" />
                                            {{ $payment->method->label() }}
                                        </span>
                                    </td>
                                    <td class="text-pine/80">{{ $payment->reference ?? '—' }}</td>
                                    <td class="whitespace-nowrap text-pine/80">{{ $payment->recorder?->name ?? '—' }}</td>
                                    <td class="text-sm">
                                        <x-status-badge :status="$payment->status" />

                                        @if ($isVoided)
                                            <p class="mt-2 max-w-xs whitespace-pre-line text-pine/70">{{ $payment->void_reason }}</p>
                                            <p class="mt-1 text-[13px] text-pine/60">
                                                {{ $payment->voider?->name ?? '—' }} ·
                                                <span dir="ltr" class="tabular-nums">{{ $payment->voided_at?->format('Y-m-d H:i') }}</span>
                                            </p>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @if (! $isVoided)
                                            @can('void-payment')
                                                @php($voidErrors = $errors->getBag('void-'.$payment->id))

                                                <details class="text-start" @if ($voidErrors->any()) open @endif>
                                                    <summary class="ui-button-danger ui-button-sm cursor-pointer list-none">
                                                        <x-icon name="ban" class="h-4 w-4" />
                                                        {{ __('Void') }}
                                                    </summary>

                                                    <form method="POST" action="{{ route('payments.void', $payment) }}" data-confirm="{{ __('Void this payment? Its amount goes back to the remaining balance.') }}" data-confirm-button="{{ __('Void payment') }}" data-confirm-tone="danger" class="mt-3 w-64 space-y-3">
                                                        @csrf
                                                        @method('PATCH')

                                                        <div>
                                                            <label for="void_reason-{{ $payment->id }}" class="ui-label">{{ __('Reason') }}</label>
                                                            <textarea id="void_reason-{{ $payment->id }}" name="void_reason" rows="2" maxlength="500" class="ui-textarea" required>{{ $voidErrors->any() ? old('void_reason') : '' }}</textarea>
                                                        </div>

                                                        <button type="submit" class="ui-button-danger ui-button-sm">
                                                            <x-icon name="ban" class="h-4 w-4" />
                                                            {{ __('Void payment') }}
                                                        </button>
                                                    </form>

                                                    @if ($voidErrors->any())
                                                        <x-input-error class="mt-2" :messages="$voidErrors->all()" />
                                                    @endif
                                                </details>
                                            @endcan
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
