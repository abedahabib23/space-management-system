<?php

namespace App\Livewire;

use App\Http\Requests\Subscriber\StoreSubscriberRequest;
use App\Http\Requests\Subscriber\UpdateSubscriberRequest;
use App\Livewire\Concerns\ValidatesWithFormRequest;
use App\Models\Subscriber;
use App\Services\SubscriberService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Add / edit a subscriber in a modal on the page that opened it (no separate page or URL).
 * Validation and rules come from the same Form Requests as the classic routes.
 * Open it with: $dispatch('open-subscriber-form') to add, $dispatch('open-subscriber-form', { id }) to edit.
 */
class SubscriberForm extends Component
{
    use ValidatesWithFormRequest;

    #[Locked]
    public ?int $subscriberId = null;

    /** Where to go after saving: the page the modal sits on (set once, never from the client). */
    #[Locked]
    public string $returnUrl = '';

    public bool $showModal = false;

    public string $full_name = '';

    public string $phone = '';

    public string $email = '';

    public string $notes = '';

    public function mount(): void
    {
        $this->returnUrl = url()->current();
    }

    #[On('open-subscriber-form')]
    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $this->subscriberId = $id;

        $subscriber = $id !== null ? Subscriber::findOrFail($id) : null;

        $this->full_name = (string) $subscriber?->full_name;
        $this->phone = (string) $subscriber?->phone;
        $this->email = (string) $subscriber?->email;
        $this->notes = (string) $subscriber?->notes;

        $this->showModal = true;
    }

    public function save(SubscriberService $subscribers): void
    {
        $data = [
            'full_name' => $this->full_name,
            'phone' => $this->phone,
            'email' => $this->email === '' ? null : $this->email,
            'notes' => $this->notes === '' ? null : $this->notes,
        ];

        if ($this->subscriberId !== null) {
            $subscriber = Subscriber::findOrFail($this->subscriberId);
            $subscribers->update($subscriber, $this->validateWithFormRequest(UpdateSubscriberRequest::class, $data, ['subscriber' => $subscriber]));
            session()->flash('success', 'Subscriber Updated Successfully');
        } else {
            $subscriber = $subscribers->create($this->validateWithFormRequest(StoreSubscriberRequest::class, $data));
            session()->flash('success', 'Subscriber Created Successfully');
        }

        $this->redirect($this->returnUrl);
    }

    public function render(): View
    {
        return view('livewire.subscriber-form');
    }
}
