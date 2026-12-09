<?php

namespace App\Http\Controllers;

use App\Http\Requests\Subscriber\IndexSubscriberRequest;
use App\Http\Requests\Subscriber\StoreSubscriberRequest;
use App\Http\Requests\Subscriber\ToggleSubscriberRequest;
use App\Http\Requests\Subscriber\UpdateSubscriberRequest;
use App\Models\Subscriber;
use App\Services\PaymentService;
use App\Services\SubscriberService;
use App\Services\SubscriptionService;
use App\Services\SubscriptionUsageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubscriberController extends Controller
{
    public function __construct(
        private readonly SubscriberService $subscriberService,
        private readonly SubscriptionService $subscriptionService,
        private readonly SubscriptionUsageService $usageService,
        private readonly PaymentService $paymentService,
    ) {}

    public function index(IndexSubscriberRequest $request): View
    {
        $filters = $request->validated();
        $subscribers = $this->subscriberService->paginate($filters);

        return view('subscribers.index', compact('subscribers', 'filters'));
    }

    public function create(): View
    {
        return view('subscribers.create');
    }

    public function store(StoreSubscriberRequest $request): RedirectResponse
    {
        $this->subscriberService->create($request->validated());

        return redirect()
            ->route('subscribers.index')
            ->with('success', 'Subscriber Created Successfully');
    }

    public function show(Subscriber $subscriber): View
    {
        $subscriber = $this->subscriberService->find($subscriber);
        $canAddSubscription = $this->subscriptionService->canCreateFor($subscriber);
        $hourBundle = $this->usageService->currentBundle($subscriber);
        $payments = $this->paymentService->history($subscriber);
        $totalRemaining = $this->paymentService->remainingForSubscriber($subscriber);

        return view('subscribers.show', compact('subscriber', 'canAddSubscription', 'hourBundle', 'payments', 'totalRemaining'));
    }

    public function edit(Subscriber $subscriber): View
    {
        return view('subscribers.edit', compact('subscriber'));
    }

    public function update(UpdateSubscriberRequest $request, Subscriber $subscriber): RedirectResponse
    {
        $this->subscriberService->update($subscriber, $request->validated());

        return redirect()
            ->route('subscribers.index')
            ->with('success', 'Subscriber Updated Successfully');
    }

    public function activate(ToggleSubscriberRequest $request, Subscriber $subscriber): RedirectResponse
    {
        $this->subscriberService->activate($subscriber);

        return redirect()
            ->route('subscribers.show', $subscriber)
            ->with('success', 'Subscriber Activated Successfully');
    }

    public function deactivate(ToggleSubscriberRequest $request, Subscriber $subscriber): RedirectResponse
    {
        $this->subscriberService->deactivate($subscriber);

        return redirect()
            ->route('subscribers.show', $subscriber)
            ->with('success', 'Subscriber Deactivated Successfully');
    }
}
