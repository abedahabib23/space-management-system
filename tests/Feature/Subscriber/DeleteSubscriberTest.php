<?php

namespace Tests\Feature\Subscriber;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Deleting and restoring a subscriber with their records (D-38, D-40).
 * Employees getting 403 on these routes is covered by AC-15 in AcceptanceCriteriaTest.
 */
class DeleteSubscriberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function destroy(Subscriber $subscriber, ?User $admin = null): TestResponse
    {
        return $this->actingAs($admin ?? $this->admin())
            ->from(route('subscribers.show', $subscriber))
            ->delete(route('subscribers.destroy', $subscriber));
    }

    /**
     * A subscriber with an expired paid subscription (one ended freeze, one voided payment)
     * and a cancelled unpaid one: nothing current and nothing owed.
     *
     * @return array{Subscriber, Subscription, Subscription, Payment, Payment, SubscriptionFreeze}
     */
    private function deletableSubscriber(): array
    {
        $subscriber = Subscriber::factory()->create(['full_name' => 'Gone Subscriber', 'phone' => '0790000001', 'email' => 'gone@example.com']);
        $expired = Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '40.00', 'created_at' => Carbon::create(2026, 11, 1)]);
        $cancelled = Subscription::factory()->for($subscriber)->cancelled()->create(['price_snapshot' => '99.00']);
        $paid = Payment::factory()->for($expired)->create(['amount' => '40.00', 'paid_on' => '2026-11-09']);
        $voided = Payment::factory()->for($expired)->voided()->create(['amount' => '15.00', 'paid_on' => '2026-11-08']);
        $freeze = SubscriptionFreeze::factory()->for($expired)->ended()->create();

        return [$subscriber, $expired, $cancelled, $paid, $voided, $freeze];
    }

    // ---------------------------------------------------------------
    // Refusals
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{string, bool}>
     */
    public static function currentSubscriptions(): array
    {
        return [
            'pending payment' => ['pending', false],
            'scheduled' => ['scheduled', false],
            'active' => ['active', false],
            'frozen' => ['frozen', false],
            'hourly pending payment' => ['pending', true],
            'hourly active' => ['active', true],
        ];
    }

    #[DataProvider('currentSubscriptions')]
    public function test_subscriber_with_a_current_subscription_cannot_be_deleted(string $state, bool $hourly): void
    {
        $admin = $this->admin();
        $subscriber = Subscriber::factory()->create();
        $factory = Subscription::factory()->for($subscriber);
        $factory = $hourly ? $factory->hourly() : $factory;
        $factory = $state === 'pending' ? $factory : $factory->{$state}();
        // Fully paid, so only the current subscription blocks the delete.
        $subscription = $factory->create(['price_snapshot' => '0.00']);
        $message = "This subscriber has a current subscription (awaiting payment, scheduled, active or frozen), so they can't be deleted.";

        $this->destroy($subscriber, $admin)
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHasErrors(['subscriber' => $message]);

        $this->assertNotSoftDeleted($subscriber);
        $this->assertNotSoftDeleted($subscription);

        $this->actingAs($admin)->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee($message)
            ->assertDontSee('action="'.route('subscribers.destroy', $subscriber).'"', false);
    }

    public function test_subscriber_who_still_owes_cannot_be_deleted_and_the_amount_is_shown(): void
    {
        $admin = $this->admin();
        $subscriber = Subscriber::factory()->create();
        $expired = Subscription::factory()->for($subscriber)->expired()->create(['price_snapshot' => '50.00']);
        Payment::factory()->for($expired)->create(['amount' => '29.99']);
        $message = "The subscriber still owes \u{2066}20.01 ILS\u{2069}, so they can't be deleted. Record the remaining payments first.";

        $this->destroy($subscriber, $admin)
            ->assertSessionHasErrors(['subscriber' => $message]);

        $this->assertNotSoftDeleted($subscriber);
        $this->assertSame(1, Payment::count());

        $this->actingAs($admin)->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee($message)
            ->assertDontSee('action="'.route('subscribers.destroy', $subscriber).'"', false);
    }

    // ---------------------------------------------------------------
    // Delete
    // ---------------------------------------------------------------

    public function test_admin_sees_the_delete_button_with_a_confirm_dialog_when_allowed(): void
    {
        [$subscriber] = $this->deletableSubscriber();

        $this->actingAs($this->admin())->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee('action="'.route('subscribers.destroy', $subscriber).'" data-confirm="', false);

        $this->actingAs(User::factory()->employee()->create())->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertDontSee('action="'.route('subscribers.destroy', $subscriber).'"', false);
    }

    public function test_admin_deletes_a_subscriber_with_their_subscriptions_payments_and_freezes(): void
    {
        $admin = $this->admin();
        [$subscriber, $expired, $cancelled, $paid, $voided, $freeze] = $this->deletableSubscriber();
        $other = Subscription::factory()->expired()->create();
        $otherPayment = Payment::factory()->for($other)->create();

        $this->destroy($subscriber, $admin)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.index'))
            ->assertSessionHas('success', 'Subscriber Deleted Successfully');

        foreach ([$subscriber, $expired, $cancelled, $paid, $voided, $freeze] as $model) {
            $this->assertSoftDeleted($model);
        }

        $this->assertSame($admin->id, Subscriber::withTrashed()->find($subscriber->id)->deleted_by);
        // Nothing of anyone else is touched, and nothing is removed for good.
        $this->assertNotSoftDeleted($other);
        $this->assertNotSoftDeleted($otherPayment);
        $this->assertDatabaseCount('subscriptions', 3);
        $this->assertDatabaseCount('payments', 3);
    }

    public function test_deleted_subscriber_leaves_lists_counts_and_pages(): void
    {
        $admin = $this->admin();
        [$subscriber, $expired] = $this->deletableSubscriber();
        $kept = Subscriber::factory()->create();
        $keptExpired = Subscription::factory()->for($kept)->expired()->create(['price_snapshot' => '0.00']);

        $this->destroy($subscriber, $admin)->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('subscribers.index'))
            ->assertOk()
            ->assertViewHas('subscribers', fn ($page): bool => collect($page->items())->pluck('id')->all() === [$kept->id]);

        $this->actingAs($admin)->get(route('subscribers.index', ['search' => 'Gone']))
            ->assertOk()
            ->assertViewHas('subscribers', fn ($page): bool => $page->total() === 0);

        // Only the expired tab can hold their records: a subscriber with a current subscription
        // or a balance can't be deleted, so the other tabs never list them anyway.
        $this->actingAs($admin)->get(route('subscriptions.index', ['view' => 'expired']))
            ->assertOk()
            ->assertViewHas('subscriptions', fn ($page): bool => collect($page->items())->pluck('id')->all() === [$keptExpired->id]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('counts', fn (array $counts): bool => $counts['subscribers'] === 1 && $counts['expired'] === 1);

        $this->actingAs($admin)->get(route('subscribers.show', $subscriber))->assertNotFound();
        $this->actingAs($admin)->get(route('subscribers.edit', $subscriber))->assertNotFound();
    }

    public function test_admin_lists_deleted_subscribers_with_a_restore_button(): void
    {
        $admin = $this->admin();
        [$subscriber] = $this->deletableSubscriber();
        $kept = Subscriber::factory()->create();

        $this->destroy($subscriber, $admin)->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('subscribers.index', ['status' => 'deleted']))
            ->assertOk()
            ->assertViewHas('subscribers', fn ($page): bool => collect($page->items())->pluck('id')->all() === [$subscriber->id])
            ->assertSee('Gone Subscriber')
            ->assertSee('action="'.route('subscribers.restore', $subscriber).'" data-confirm="', false)
            ->assertDontSee(route('subscribers.show', $subscriber).'"', false)
            ->assertDontSee($kept->full_name);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function childRoutes(): array
    {
        return [
            'record payment' => ['pay'],
            'collect payment' => ['collect'],
            'cancel subscription' => ['cancel'],
            'freeze' => ['freeze'],
            'unfreeze' => ['unfreeze'],
            'renew' => ['renew'],
            'void payment' => ['void'],
            'add subscription' => ['add'],
        ];
    }

    #[DataProvider('childRoutes')]
    public function test_deleted_subscribers_records_cannot_be_acted_on(string $action): void
    {
        $admin = $this->admin();
        [$subscriber, $expired, , $paid, , $freeze] = $this->deletableSubscriber();
        $this->destroy($subscriber, $admin)->assertSessionHasNoErrors();
        $before = [Payment::withTrashed()->count(), Subscription::withTrashed()->count(), SubscriptionFreeze::withTrashed()->count()];
        $payment = ['amount' => '1.00', 'paid_on' => '2026-12-09', 'method' => 'cash', 'form_token' => (string) Str::uuid()];

        $this->actingAs($admin);

        $response = match ($action) {
            'pay' => $this->post(route('subscriptions.payments.store', $expired), $payment),
            'collect' => $this->post(route('subscribers.payments.collect', $subscriber), $payment),
            'cancel' => $this->patch(route('subscriptions.cancel', $expired)),
            'freeze' => $this->post(route('subscriptions.freezes.store', $expired), ['starts_on' => '2026-12-10', 'ends_on' => '2026-12-11']),
            'unfreeze' => $this->patch(route('freezes.unfreeze', $freeze)),
            'renew' => $this->post(route('subscriptions.renew', $expired)),
            'void' => $this->patch(route('payments.void', $paid), ['void_reason' => 'Mistake.']),
            'add' => $this->get(route('subscribers.subscriptions.create', $subscriber)),
        };

        $response->assertNotFound();
        $this->assertSame($before, [Payment::withTrashed()->count(), Subscription::withTrashed()->count(), SubscriptionFreeze::withTrashed()->count()]);
        $this->assertSame(PaymentStatus::Confirmed, Payment::withTrashed()->find($paid->id)->status);
    }

    // ---------------------------------------------------------------
    // Restore
    // ---------------------------------------------------------------

    public function test_restore_brings_back_exactly_what_was_there(): void
    {
        $admin = $this->admin();
        [$subscriber, $expired, $cancelled, $paid, $voided, $freeze] = $this->deletableSubscriber();
        $this->destroy($subscriber, $admin)->assertSessionHasNoErrors();

        $this->actingAs($admin)->patch(route('subscribers.restore', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHas('success', 'Subscriber Restored Successfully');

        foreach ([$subscriber, $expired, $cancelled, $paid, $voided, $freeze] as $model) {
            $this->assertNotSoftDeleted($model);
        }

        $this->assertNull($subscriber->fresh()->deleted_by);
        $this->assertSame(SubscriptionStatus::Cancelled, $cancelled->fresh()->status);
        $this->assertSame(SubscriptionStatus::Expired, $expired->fresh()->status);
        $this->assertSame(PaymentStatus::Voided, $voided->fresh()->status);
        $this->assertSame(PaymentStatus::Confirmed, $paid->fresh()->status);
        $this->assertSame('0.00', $expired->fresh()->remainingAmount());

        $this->actingAs($admin)->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee('Gone Subscriber');
    }

    public function test_restoring_a_subscriber_who_is_not_deleted_returns_not_found(): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->actingAs($this->admin())
            ->patch(route('subscribers.restore', $subscriber))
            ->assertNotFound();
    }

    public function test_deleting_an_already_deleted_subscriber_returns_not_found(): void
    {
        $subscriber = Subscriber::factory()->trashed()->create();

        $this->actingAs($this->admin())
            ->delete(route('subscribers.destroy', $subscriber))
            ->assertNotFound();
    }

    // ---------------------------------------------------------------
    // Phone and email of a deleted subscriber
    // ---------------------------------------------------------------

    public function test_a_deleted_subscribers_phone_or_email_asks_for_a_restore(): void
    {
        $admin = $this->admin();
        [$subscriber] = $this->deletableSubscriber();
        $this->destroy($subscriber, $admin)->assertSessionHasNoErrors();
        $live = Subscriber::factory()->create();

        $this->actingAs($admin)->post(route('subscribers.store'), [
            'full_name' => 'Someone',
            'phone' => '079-000-0001',
            'email' => 'GONE@example.com',
        ])->assertSessionHasErrors([
            'phone' => 'A deleted subscriber already has this phone. Restore them instead.',
            'email' => 'A deleted subscriber already has this email. Restore them instead.',
        ]);

        $this->actingAs($admin)->put(route('subscribers.update', $live), [
            'phone' => '0790000001',
        ])->assertSessionHasErrors(['phone' => 'A deleted subscriber already has this phone. Restore them instead.']);

        // A live duplicate keeps the usual message.
        $this->actingAs($admin)->post(route('subscribers.store'), [
            'full_name' => 'Someone',
            'phone' => $live->phone,
        ])->assertSessionHasErrors(['phone' => 'The phone has already been taken.']);

        $this->assertSame(1, Subscriber::count());
    }

    // ---------------------------------------------------------------
    // The Deleted filter
    // ---------------------------------------------------------------

    public function test_deleted_filter_is_offered_to_admins_only(): void
    {
        $this->actingAs($this->admin())->get(route('subscribers.index'))
            ->assertOk()
            ->assertSee('<option value="deleted"', false);

        $this->actingAs(User::factory()->employee()->create())->get(route('subscribers.index'))
            ->assertOk()
            ->assertDontSee('<option value="deleted"', false);
    }

    public function test_employee_cannot_list_deleted_subscribers_by_query_or_json_body(): void
    {
        $employee = User::factory()->employee()->create();
        Subscriber::factory()->trashed()->create();

        $this->actingAs($employee)->get(route('subscribers.index', ['status' => 'deleted']))->assertForbidden();
        $this->actingAs($employee)->json('GET', route('subscribers.index'), ['status' => 'deleted'])->assertForbidden();
    }
}
