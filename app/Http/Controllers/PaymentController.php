<?php

namespace App\Http\Controllers;

use App\Http\Requests\Payment\CollectPaymentRequest;
use App\Http\Requests\Payment\StorePaymentRequest;
use App\Http\Requests\Payment\VoidPaymentRequest;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService) {}

    public function store(StorePaymentRequest $request, Subscription $subscription): RedirectResponse
    {
        $payment = $this->paymentService->record($subscription, $request->validated(), $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscription->subscriber_id)
            ->with('success', $payment->wasRecentlyCreated ? 'Payment Recorded Successfully' : 'Payment Already Recorded');
    }

    public function collect(CollectPaymentRequest $request, Subscriber $subscriber): RedirectResponse
    {
        $payments = $this->paymentService->collect($subscriber, $request->validated(), $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscriber)
            ->with('success', $payments->first()->wasRecentlyCreated ? 'Payment Collected Successfully' : 'Payment Already Recorded');
    }

    public function void(VoidPaymentRequest $request, Payment $payment): RedirectResponse
    {
        $subscriberId = $this->paymentService->void($payment, $request->validated('void_reason'), $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscriberId)
            ->with('success', 'Payment Voided Successfully');
    }
}
