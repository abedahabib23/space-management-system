<?php

namespace App\Http\Controllers;

use App\Http\Requests\Subscription\CancelSubscriptionRequest;
use App\Http\Requests\Subscription\IndexSubscriptionRequest;
use App\Http\Requests\Subscription\StoreSubscriptionRequest;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Services\PlanService;
use App\Services\RenewalService;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly PlanService $planService,
        private readonly RenewalService $renewalService,
    ) {}

    public function index(IndexSubscriptionRequest $request): View
    {
        $view = $request->validated('view') ?? 'near_expiry';
        $subscriptions = $this->subscriptionService->paginate(['view' => $view]);

        return view('subscriptions.index', compact('subscriptions', 'view'));
    }

    public function create(Subscriber $subscriber): View|RedirectResponse
    {
        $refusal = $this->subscriptionService->createRefusal($subscriber);

        if ($refusal !== null) {
            return redirect()
                ->route('subscribers.show', $subscriber)
                ->withErrors(['subscription' => $refusal]);
        }

        $dayPlansBlocked = $this->subscriptionService->blocksDayPlans($subscriber);
        $plans = $this->planService->activeOptions($dayPlansBlocked);

        return view('subscriptions.create', compact('subscriber', 'plans', 'dayPlansBlocked'));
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
        $this->subscriptionService->cancel($subscription, $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscription->subscriber_id)
            ->with('success', 'Subscription Cancelled Successfully');
    }

    public function renew(Request $request, Subscription $subscription): RedirectResponse
    {
        $this->renewalService->renew($subscription, $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscription->subscriber_id)
            ->with('success', 'Subscription Renewed Successfully');
    }
}
