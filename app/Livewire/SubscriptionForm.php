<?php

namespace App\Livewire;

use App\Http\Requests\Subscription\StoreSubscriptionRequest;
use App\Livewire\Concerns\ValidatesWithFormRequest;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Services\PlanService;
use App\Services\SubscriptionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Add a subscription for one subscriber in a modal on the subscriber page (no separate page).
 * The same refusals, plan list, Form Request and service as the classic create/store routes.
 * Open it with: $dispatch('open-subscription-form').
 */
class SubscriptionForm extends Component
{
    use ValidatesWithFormRequest;

    #[Locked]
    public int $subscriberId;

    /** Where to go after saving: the page the modal sits on (set once, never from the client). */
    #[Locked]
    public string $returnUrl = '';

    /** Why no subscription can be added now (shown instead of the form), or null. */
    #[Locked]
    public ?string $refusal = null;

    /** A current day-based subscription leaves only hourly plans to add (D-06, D-35). */
    #[Locked]
    public bool $dayPlansBlocked = false;

    public bool $showModal = false;

    public string $plan_id = '';

    public string $starts_on = '';

    public string $start_time = '';

    public function mount(int $subscriberId): void
    {
        $this->subscriberId = $subscriberId;
        $this->returnUrl = url()->current();
    }

    #[On('open-subscription-form')]
    public function open(SubscriptionService $subscriptions): void
    {
        $this->resetValidation();
        unset($this->plans);

        $subscriber = Subscriber::findOrFail($this->subscriberId);

        $this->refusal = $subscriptions->createRefusal($subscriber);
        $this->dayPlansBlocked = $this->refusal === null && $subscriptions->blocksDayPlans($subscriber);

        $this->plan_id = '';
        $this->starts_on = today()->format('Y-m-d');
        $this->start_time = '';

        $this->showModal = true;
    }

    /**
     * The plans that can be chosen; nothing is loaded until the modal is open with no refusal.
     *
     * @return Collection<int, Plan>
     */
    #[Computed]
    public function plans(): Collection
    {
        if (! $this->showModal || $this->refusal !== null) {
            return new Collection;
        }

        return app(PlanService::class)->activeOptions($this->dayPlansBlocked);
    }

    #[Computed]
    public function isHourly(): bool
    {
        return (bool) $this->plans->firstWhere('id', (int) $this->plan_id)?->isHourly();
    }

    public function save(SubscriptionService $subscriptions): void
    {
        $this->resetValidation();

        $subscriber = Subscriber::findOrFail($this->subscriberId);

        $data = [
            'plan_id' => $this->plan_id === '' ? null : $this->plan_id,
            'starts_on' => $this->starts_on === '' ? null : $this->starts_on,
        ];

        if ($this->isHourly) {
            $data['start_time'] = $this->start_time === '' ? null : $this->start_time;
        }

        $subscriptions->create($subscriber, $this->validateWithFormRequest(StoreSubscriptionRequest::class, $data, ['subscriber' => $subscriber]));
        session()->flash('success', 'Subscription Created Successfully');

        $this->redirect($this->returnUrl);
    }

    public function render(): View
    {
        return view('livewire.subscription-form');
    }
}
