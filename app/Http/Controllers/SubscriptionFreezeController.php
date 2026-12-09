<?php

namespace App\Http\Controllers;

use App\Enums\FreezeStatus;
use App\Http\Requests\SubscriptionFreeze\StoreSubscriptionFreezeRequest;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Services\FreezeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SubscriptionFreezeController extends Controller
{
    public function __construct(private readonly FreezeService $freezeService) {}

    public function store(StoreSubscriptionFreezeRequest $request, Subscription $subscription): RedirectResponse
    {
        $freeze = $this->freezeService->freeze($subscription, $request->validated(), $request->user()->id);

        return redirect()
            ->route('subscribers.show', $subscription->subscriber_id)
            ->with('success', $freeze->status === FreezeStatus::Running ? 'Subscription Frozen Successfully' : 'Freeze Scheduled Successfully');
    }

    public function unfreeze(Request $request, SubscriptionFreeze $freeze): RedirectResponse
    {
        $freeze = $this->freezeService->unfreeze($freeze, $request->user()->id);

        return redirect()
            ->route('subscribers.show', $freeze->subscription->subscriber_id)
            ->with('success', $freeze->status === FreezeStatus::Cancelled ? 'Freeze Cancelled Successfully' : 'Subscription Unfrozen Successfully');
    }
}
