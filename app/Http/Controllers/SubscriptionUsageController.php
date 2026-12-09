<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubscriptionUsage\DeleteSubscriptionUsageRequest;
use App\Http\Requests\SubscriptionUsage\StoreSubscriptionUsageRequest;
use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Services\SubscriptionUsageService;
use Illuminate\Http\RedirectResponse;

class SubscriptionUsageController extends Controller
{
    public function __construct(private readonly SubscriptionUsageService $usageService) {}

    public function store(StoreSubscriptionUsageRequest $request, Subscription $subscription): RedirectResponse
    {
        $this->usageService->record($subscription, $request->validated(), $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscription->subscriber_id)
            ->with('success', 'Hours Recorded Successfully');
    }

    public function destroy(DeleteSubscriptionUsageRequest $request, SubscriptionUsage $usage): RedirectResponse
    {
        $subscriberId = $this->usageService->delete($usage, $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscriberId)
            ->with('success', 'Hours Entry Deleted Successfully');
    }
}
