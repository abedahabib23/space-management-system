<?php

namespace Tests\Feature\Livewire;

use App\Livewire\SubscriberForm;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriberFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_add_a_subscriber_from_the_modal(): void
    {
        $this->actingAs(User::factory()->employee()->create());

        Livewire::test(SubscriberForm::class)
            ->call('open')
            ->assertSet('showModal', true)
            ->assertSet('subscriberId', null)
            ->set('full_name', 'Sara Khaled')
            ->set('phone', '0599 123-456')
            ->set('email', 'Sara@Example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $subscriber = Subscriber::sole();
        $this->assertSame('Sara Khaled', $subscriber->full_name);
        $this->assertSame('0599123456', $subscriber->phone);
        $this->assertSame('sara@example.com', $subscriber->email);
        $this->assertTrue($subscriber->is_active);
        $this->assertSame('Subscriber Created Successfully', session('success'));
    }

    public function test_the_same_rules_as_the_form_request_apply(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        Subscriber::factory()->create(['phone' => '0599000111']);
        Subscriber::factory()->create(['phone' => '0599000222'])->delete();

        Livewire::test(SubscriberForm::class)
            ->call('open')
            ->call('save')
            ->assertHasErrors(['full_name' => 'required', 'phone' => 'required']);

        Livewire::test(SubscriberForm::class)
            ->call('open')
            ->set('full_name', 'Taken')
            ->set('phone', '0599000111')
            ->call('save')
            ->assertHasErrors('phone');

        Livewire::test(SubscriberForm::class)
            ->call('open')
            ->set('full_name', 'Deleted one')
            ->set('phone', '0599000222')
            ->call('save')
            ->assertHasErrors(['phone']);

        $this->assertSame(2, Subscriber::withTrashed()->count());
    }

    public function test_staff_edit_a_subscriber_and_their_own_phone_is_not_a_duplicate(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        $subscriber = Subscriber::factory()->create(['full_name' => 'Old Name', 'phone' => '0599000333']);

        Livewire::test(SubscriberForm::class)
            ->call('open', $subscriber->id)
            ->assertSet('subscriberId', $subscriber->id)
            ->assertSet('full_name', 'Old Name')
            ->assertSet('phone', '0599000333')
            ->set('full_name', 'New Name')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame('New Name', $subscriber->fresh()->full_name);
        $this->assertSame('Subscriber Updated Successfully', session('success'));
    }

    public function test_the_edited_record_id_cannot_be_changed_from_the_browser(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        $subscriber = Subscriber::factory()->create();
        $other = Subscriber::factory()->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(SubscriberForm::class)
            ->call('open', $subscriber->id)
            ->set('subscriberId', $other->id);
    }

    public function test_pages_open_the_modal_instead_of_linking_to_the_old_pages(): void
    {
        $this->actingAs(User::factory()->employee()->create());
        $subscriber = Subscriber::factory()->create();

        $this->get(route('subscribers.index'))
            ->assertOk()
            ->assertSee("\$dispatch('open-subscriber-form')", false)
            ->assertSee("\$dispatch('open-subscriber-form', { id: {$subscriber->id} })", false)
            ->assertDontSee('href="'.route('subscribers.create').'"', false)
            ->assertDontSee('href="'.route('subscribers.edit', $subscriber).'"', false)
            ->assertSeeLivewire(SubscriberForm::class);

        $this->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee("\$dispatch('open-subscriber-form', { id: {$subscriber->id} })", false)
            ->assertDontSee('href="'.route('subscribers.edit', $subscriber).'"', false)
            ->assertSeeLivewire(SubscriberForm::class);
    }

    public function test_guests_cannot_save(): void
    {
        Livewire::test(SubscriberForm::class)
            ->call('open')
            ->set('full_name', 'Guest')
            ->set('phone', '0599000444')
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, Subscriber::count());
    }
}
