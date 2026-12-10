<?php

namespace Tests\Feature\Ui;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\Subscription;
use App\Models\SubscriptionFreeze;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Confirm dialogs (docs/ui/design-system.md): state-changing forms carry data-confirm,
 * data-confirm-button and, for destructive actions only, data-confirm-tone="danger".
 * resources/js/ui.js turns them into SweetAlert2 dialogs. The delete and restore forms
 * are covered in PlanManagementTest, StaffManagementTest and DeleteSubscriberTest.
 */
class ConfirmDialogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0));
    }

    /**
     * The form posting to $action asks for confirmation, with the danger tone only when $danger.
     */
    private function assertConfirmForm(TestResponse $response, string $action, bool $danger): void
    {
        $response->assertSee('action="'.$action.'" data-confirm="', false);

        $this->assertSame(
            1,
            preg_match('/<form\b[^>]*\baction="'.preg_quote($action, '/').'"[^>]*>/', $response->getContent(), $match),
            "No form posts to {$action}."
        );

        $tag = $match[0];
        $this->assertMatchesRegularExpression('/\bdata-confirm="[^"]+"/', $tag);
        $this->assertMatchesRegularExpression('/\bdata-confirm-button="[^"]+"/', $tag);

        if ($danger) {
            $this->assertStringContainsString('data-confirm-tone="danger"', $tag);
        } else {
            $this->assertStringNotContainsString('data-confirm-tone', $tag);
        }
    }

    private function showSubscriber(Subscriber $subscriber, User $user): TestResponse
    {
        return $this->actingAs($user)->get(route('subscribers.show', $subscriber))->assertOk();
    }

    public function test_subscriber_deactivate_is_a_danger_confirm_and_activate_is_not(): void
    {
        $admin = User::factory()->admin()->create();
        $active = Subscriber::factory()->create();
        $inactive = Subscriber::factory()->inactive()->create();

        $this->assertConfirmForm($this->showSubscriber($active, $admin), route('subscribers.deactivate', $active), danger: true);
        $this->assertConfirmForm($this->showSubscriber($inactive, $admin), route('subscribers.activate', $inactive), danger: false);
    }

    public function test_plan_deactivate_is_a_danger_confirm_and_activate_is_not(): void
    {
        $admin = User::factory()->admin()->create();
        $active = Plan::factory()->create();
        $inactive = Plan::factory()->inactive()->create();

        $this->assertConfirmForm(
            $this->actingAs($admin)->get(route('plans.show', $active))->assertOk(),
            route('plans.deactivate', $active),
            danger: true
        );
        $this->assertConfirmForm(
            $this->actingAs($admin)->get(route('plans.show', $inactive))->assertOk(),
            route('plans.activate', $inactive),
            danger: false
        );
    }

    public function test_staff_deactivate_is_a_danger_confirm(): void
    {
        $employee = User::factory()->employee()->create();

        $this->assertConfirmForm(
            $this->actingAs(User::factory()->admin()->create())->get(route('staff.index'))->assertOk(),
            route('staff.deactivate', $employee),
            danger: true
        );
    }

    public function test_staff_activate_is_a_plain_confirm(): void
    {
        $employee = User::factory()->employee()->inactive()->create();

        $this->assertConfirmForm(
            $this->actingAs(User::factory()->admin()->create())->get(route('staff.index'))->assertOk(),
            route('staff.activate', $employee),
            danger: false
        );
    }

    public function test_cancel_subscription_and_void_payment_are_danger_confirms(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->active()->create();
        $payment = Payment::factory()->for($subscription)->create();

        $response = $this->showSubscriber($subscriber, User::factory()->admin()->create());

        $this->assertConfirmForm($response, route('subscriptions.cancel', $subscription), danger: true);
        $this->assertConfirmForm($response, route('payments.void', $payment), danger: true);
    }

    public function test_unfreeze_is_a_plain_confirm_and_cancel_freeze_is_a_danger_confirm(): void
    {
        $employee = User::factory()->employee()->create();

        $frozenSubscriber = Subscriber::factory()->create();
        $frozen = Subscription::factory()->for($frozenSubscriber)->frozen()->create(['starts_on' => '2026-11-13', 'ends_on' => '2026-12-12']);
        $running = SubscriptionFreeze::factory()->for($frozen)->running()->create();

        $plannedSubscriber = Subscriber::factory()->create();
        $active = Subscription::factory()->for($plannedSubscriber)->active()->create(['starts_on' => '2026-11-30', 'ends_on' => '2026-12-29']);
        $planned = SubscriptionFreeze::factory()->for($active)->create(['starts_on' => '2026-12-12', 'ends_on' => '2026-12-13', 'days' => 2]);

        $this->assertConfirmForm($this->showSubscriber($frozenSubscriber, $employee), route('freezes.unfreeze', $running), danger: false);
        $this->assertConfirmForm($this->showSubscriber($plannedSubscriber, $employee), route('freezes.unfreeze', $planned), danger: true);
    }

    public function test_renew_is_a_plain_confirm(): void
    {
        $subscriber = Subscriber::factory()->create();
        $subscription = Subscription::factory()->for($subscriber)->active()
            ->create(['starts_on' => '2026-11-13', 'ends_on' => '2026-12-12', 'max_freeze_days_snapshot' => 0]);
        Payment::factory()->for($subscription)->create(['amount' => $subscription->price_snapshot]);

        $this->assertConfirmForm(
            $this->showSubscriber($subscriber, User::factory()->employee()->create()),
            route('subscriptions.renew', $subscription),
            danger: false
        );
    }

    public function test_no_view_uses_native_browser_confirms(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
        $checked = 0;

        foreach ($files as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            $checked++;

            $this->assertStringNotContainsStringIgnoringCase('onsubmit=', $contents, "{$file->getPathname()} uses onsubmit=; use data-confirm instead.");
            $this->assertStringNotContainsString('confirm(', $contents, "{$file->getPathname()} calls confirm(); use data-confirm instead.");
        }

        $this->assertGreaterThan(0, $checked);
    }
}
