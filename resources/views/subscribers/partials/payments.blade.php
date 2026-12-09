{{-- Manual payments: a form per subscription that still has something owed, and the payment history. --}}
{{-- A refusal whose form is no longer drawn (paid in full or voided meanwhile by someone else)
     is shown at the top of the section, so it never disappears silently.
     A single PHP block on purpose: see GOTCHA-005. --}}
@php
    $payableSubscriptions = $subscriber->subscriptions->filter(fn ($subscription) => $subscription->canReceivePayment());
    $drawnBags = $payableSubscriptions->toBase()->map(fn ($subscription) => 'payment-'.$subscription->id)
        ->merge($payments->toBase()->reject(fn ($payment) => $payment->status === \App\Enums\PaymentStatus::Voided)->map(fn ($payment) => 'void-'.$payment->id))
        ->push('default')
        ->all();
    $orphanErrors = collect($errors->getBags())
        ->filter(fn ($bag, $name) => (str_starts_with($name, 'payment-') || str_starts_with($name, 'void-')) && ! in_array($name, $drawnBags, true))
        ->flatMap(fn ($bag) => $bag->all())
        ->all();
@endphp

<section aria-labelledby="payments-heading" class="ui-panel">
    <div class="flex flex-wrap items-baseline justify-between gap-4 p-6 sm:px-8">
        <h2 id="payments-heading" class="text-lg font-semibold">{{ __('Payments') }}</h2>

        <p class="text-[15px]">
            <span class="text-pine/60">{{ __('Remaining balance') }}</span>
            <span class="ms-1 text-2xl font-semibold tabular-nums"><span dir="ltr">{{ $totalRemaining }} {{ config('app.currency') }}</span></span>
        </p>
    </div>

    @if ($orphanErrors !== [])
        <div class="px-6 pb-4 sm:px-8">
            <x-input-error class="text-red-700!" :messages="$orphanErrors" />
        </div>
    @endif

    @foreach ($payableSubscriptions as $subscription)
        @php($paymentErrors = $errors->getBag('payment-'.$subscription->id))
        @php($remaining = $subscription->remainingAmount())

        <div class="border-t border-rule px-6 py-5 sm:px-8">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h3 class="font-semibold">{{ $subscription->plan->name }}</h3>
                    <p class="mt-1 text-sm text-pine/60">
                        <span dir="ltr">{{ $subscription->starts_on->format('Y-m-d') }} – {{ $subscription->ends_on->format('Y-m-d') }}</span>
                        · {{ $subscription->status->label() }}
                    </p>
                </div>

                <p class="text-[15px]">
                    <span class="text-pine/60">{{ __('Remaining') }}</span>
                    <span class="ms-1 font-semibold tabular-nums"><span dir="ltr">{{ $remaining }} {{ config('app.currency') }}</span></span>
                </p>
            </div>

            <form method="POST" action="{{ route('subscriptions.payments.store', $subscription) }}" class="mt-4 flex flex-wrap items-end gap-4">
                @csrf
                <input type="hidden" name="form_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

                <div class="w-36">
                    <label for="amount-{{ $subscription->id }}" class="ui-label">{{ __('Amount') }} ({{ config('app.currency') }})</label>
                    <input id="amount-{{ $subscription->id }}" name="amount" type="number" step="0.01" min="0.01" max="{{ $remaining }}" inputmode="decimal" class="ui-input tabular-nums" value="{{ $paymentErrors->any() ? old('amount', $remaining) : $remaining }}" required dir="ltr">
                </div>

                <div>
                    <label for="paid_on-{{ $subscription->id }}" class="ui-label">{{ __('Date') }}</label>
                    <input id="paid_on-{{ $subscription->id }}" name="paid_on" type="date" class="ui-input" value="{{ $paymentErrors->any() ? old('paid_on', today()->format('Y-m-d')) : today()->format('Y-m-d') }}" min="{{ $subscription->created_at->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" required dir="ltr">
                </div>

                <div>
                    @php($selectedMethod = $paymentErrors->any() ? old('method') : null)
                    <label for="method-{{ $subscription->id }}" class="ui-label">{{ __('Method') }}</label>
                    <select id="method-{{ $subscription->id }}" name="method" class="ui-select" required>
                        @foreach (\App\Enums\PaymentMethod::cases() as $method)
                            <option value="{{ $method->value }}" @selected($selectedMethod === $method->value)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="w-48">
                    <label for="reference-{{ $subscription->id }}" class="ui-label">{{ __('Reference') }} <span class="font-normal text-pine/60">{{ __('(optional)') }}</span></label>
                    <input id="reference-{{ $subscription->id }}" name="reference" type="text" maxlength="100" class="ui-input" value="{{ $paymentErrors->any() ? old('reference') : '' }}">
                </div>

                <button type="submit" class="ui-button">{{ __('Record payment') }}</button>
            </form>

            @if ($paymentErrors->any())
                <x-input-error class="mt-3 text-red-700!" :messages="$paymentErrors->all()" />
            @endif
        </div>
    @endforeach

    @if ($payments->isEmpty())
        <p class="border-t border-rule px-6 py-5 text-[15px] text-pine/70 sm:px-8">{{ __('No payments yet.') }}</p>
    @else
        <div class="relative overflow-x-auto border-t border-rule">
            <table class="min-w-full text-[15px]">
                <thead>
                    <tr class="text-sm text-pine/60">
                        <th scope="col" class="px-6 py-3 text-start font-medium sm:ps-8">{{ __('Date') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Plan') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Amount') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Method') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Reference') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Recorded by') }}</th>
                        <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Status') }}</th>
                        <th scope="col" class="px-6 py-3 text-end font-medium sm:pe-8"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payments as $payment)
                        @php($isVoided = $payment->status === \App\Enums\PaymentStatus::Voided)

                        <tr class="border-t border-rule align-top">
                            <td class="whitespace-nowrap px-6 py-3 tabular-nums text-pine/80 sm:ps-8"><span dir="ltr">{{ $payment->paid_on->format('Y-m-d') }}</span></td>
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80">{{ $payment->subscription->plan->name }}</td>
                            <td @class(['whitespace-nowrap px-6 py-3 font-medium tabular-nums', 'text-pine/50 line-through' => $isVoided])><span dir="ltr">{{ $payment->amount }} {{ config('app.currency') }}</span></td>
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80">{{ $payment->method->label() }}</td>
                            <td class="px-6 py-3 text-pine/80">{{ $payment->reference ?? '—' }}</td>
                            <td class="whitespace-nowrap px-6 py-3 text-pine/80">{{ $payment->recorder?->name ?? '—' }}</td>
                            <td class="px-6 py-3 text-sm">
                                {{ $payment->status->label() }}

                                @if ($isVoided)
                                    <p class="mt-1 max-w-xs whitespace-pre-line text-pine/70">{{ $payment->void_reason }}</p>
                                    <p class="mt-1 text-pine/60">
                                        {{ $payment->voider?->name ?? '—' }} ·
                                        <span dir="ltr" class="tabular-nums">{{ $payment->voided_at?->format('Y-m-d H:i') }}</span>
                                    </p>
                                @endif
                            </td>
                            <td class="px-6 py-2 text-end sm:pe-8">
                                @if (! $isVoided)
                                    @can('void-payment')
                                        @php($voidErrors = $errors->getBag('void-'.$payment->id))

                                        <details class="text-start" @if ($voidErrors->any()) open @endif>
                                            <summary class="ui-button-danger cursor-pointer list-none">{{ __('Void') }}</summary>

                                            <form method="POST" action="{{ route('payments.void', $payment) }}" class="mt-3 w-64 space-y-3" onsubmit="return confirm(@js(__('Void this payment? Its amount goes back to the remaining balance.')))">
                                                @csrf
                                                @method('PATCH')

                                                <div>
                                                    <label for="void_reason-{{ $payment->id }}" class="ui-label">{{ __('Reason') }}</label>
                                                    <textarea id="void_reason-{{ $payment->id }}" name="void_reason" rows="2" maxlength="500" class="ui-textarea" required>{{ $voidErrors->any() ? old('void_reason') : '' }}</textarea>
                                                </div>

                                                <button type="submit" class="ui-button-danger">{{ __('Void payment') }}</button>
                                            </form>

                                            @if ($voidErrors->any())
                                                <x-input-error class="mt-2 text-red-700!" :messages="$voidErrors->all()" />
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
</section>
