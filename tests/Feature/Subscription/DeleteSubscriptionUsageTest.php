<?php

namespace Tests\Feature\Subscription;

use App\Models\Subscription;
use App\Models\SubscriptionUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DeleteSubscriptionUsageTest extends TestCase
{
    use RefreshDatabase;

    private Subscription $subscription;

    private SubscriptionUsage $kept;

    private SubscriptionUsage $wrong;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));

        $this->subscription = Subscription::factory()->active()->hourBundle(10)->create();
        $this->kept = SubscriptionUsage::factory()->for($this->subscription)->create(['minutes' => 60]);
        $this->wrong = SubscriptionUsage::factory()->for($this->subscription)->create(['minutes' => 90]);
    }

    public function test_admin_deletes_an_entry_and_its_time_returns_to_the_balance(): void
    {
        $admin = User::factory()->admin()->create();
        $this->assertSame(450, $this->subscription->remainingMinutes());

        $this->actingAs($admin)
            ->delete(route('usages.destroy', $this->wrong))
            ->assertRedirect(route('subscribers.show', $this->subscription->subscriber_id))
            ->assertSessionHas('success', 'Hours Entry Deleted Successfully');

        // Kept as an audit trail: soft deleted, with who deleted it.
        $this->assertSoftDeleted($this->wrong);
        $this->assertSame($admin->id, $this->wrong->fresh()->deleted_by);
        $this->assertNotSoftDeleted($this->kept);
        $this->assertNull($this->kept->fresh()->deleted_by);
        $this->assertSame(540, $this->subscription->fresh()->remainingMinutes());

        $this->actingAs($admin)
            ->get(route('subscribers.show', $this->subscription->subscriber_id))
            ->assertOk()
            ->assertSee('9 h');
    }

    public function test_a_deleted_entry_is_not_listed_and_can_not_be_deleted_again(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->delete(route('usages.destroy', $this->wrong));

        $this->actingAs($admin)
            ->get(route('subscribers.show', $this->subscription->subscriber_id))
            ->assertOk()
            ->assertDontSee(route('usages.destroy', $this->wrong));

        $this->actingAs($admin)
            ->delete(route('usages.destroy', $this->wrong))
            ->assertNotFound();
    }

    public function test_employee_can_not_delete_and_sees_no_delete_button(): void
    {
        $employee = User::factory()->employee()->create();

        $this->actingAs($employee)
            ->delete(route('usages.destroy', $this->wrong))
            ->assertForbidden();

        $this->assertNotSoftDeleted($this->wrong);
        $this->assertSame(450, $this->subscription->fresh()->remainingMinutes());

        $this->actingAs($employee)
            ->get(route('subscribers.show', $this->subscription->subscriber_id))
            ->assertOk()
            ->assertSee('1 h 30 min')
            ->assertDontSee(route('usages.destroy', $this->wrong));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('subscribers.show', $this->subscription->subscriber_id))
            ->assertSee(route('usages.destroy', $this->wrong));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->delete(route('usages.destroy', $this->wrong))->assertRedirect(route('login'));

        $this->assertModelExists($this->wrong);
    }
}
