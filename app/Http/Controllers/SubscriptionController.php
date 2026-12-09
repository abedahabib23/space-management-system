<?php

namespace App\Http\Controllers;

use App\Http\Requests\Subscription\CancelSubscriptionRequest;
use App\Http\Requests\Subscription\IndexSubscriptionRequest;
use App\Http\Requests\Subscription\StoreSubscriptionRequest;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Services\PlanService;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly PlanService $planService,
    ) {}

    public function index(IndexSubscriptionRequest $request): View
    {
        $view = $request->validated('view') ?? 'near_expiry';
        $subscriptions = $this->subscriptionService->paginate(['view' => $view]);

        return view('subscriptions.index', compact('subscriptions', 'view'));
    }

    public function create(Subscriber $subscriber): View|RedirectResponse
    {
        if (! $this->subscriptionService->canCreateFor($subscriber)) {
            return redirect()
                ->route('subscribers.show', $subscriber)
                ->withErrors(['subscription' => $subscriber->is_active
                    ? __('This subscriber already has a current subscription (awaiting payment, scheduled, active or frozen).')
                    : __('This subscriber is inactive.')]);
        }

        $plans = $this->planService->activeOptions();

        return view('subscriptions.create', compact('subscriber', 'plans'));
    }

    public function store(StoreSubscriptionRequest $request, Subscriber $subscriber): RedirectResponse
    {
        $this->subscriptionService->create($subscriber, $request->validated());

        return redirect()
            ->route('subscribers.show', $subscriber)
            ->with('success', 'Subscription Created Successfully');
    }

    public function cancel(CancelSubscriptionRequest $request, Subscription $subscription): RedirectResponse
    {
        $this->subscriptionService->cancel($subscription);

        return redirect()
            ->route('subscribers.show', $subscription->subscriber_id)
            ->with('success', 'Subscription Cancelled Successfully');
    }
}
