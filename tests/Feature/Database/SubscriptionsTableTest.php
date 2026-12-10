<?php

namespace Tests\Feature\Database;

use App\Models\Plan;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SubscriptionsTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'subscriber_id' => Subscriber::factory()->create()->id,
            'plan_id' => Plan::factory()->create()->id,
            'created_by' => User::factory()->create()->id,
            'price_snapshot' => '49.90',
            'duration_days_snapshot' => 30,
            'max_freeze_days_snapshot' => 7,
            'starts_on' => '2026-12-09',
            'ends_on' => '2027-01-07',
            'status' => 'pending_payment',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    public function test_table_has_the_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('subscriptions', [
            'id',
            'subscriber_id',
            'plan_id',
            'previous_subscription_id',
            'created_by',
            'price_snapshot',
            'duration_days_snapshot',
            'max_freeze_days_snapshot',
            'duration_unit_snapshot',
            'duration_hours_snapshot',
            'starts_at',
            'ends_at',
            'starts_on',
            'ends_on',
            'status',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_known_status_is_accepted(): void
    {
        DB::table('subscriptions')->insert($this->row(['status' => 'frozen']));

        $this->assertDatabaseHas('subscriptions', ['status' => 'frozen']);
    }

    public function test_new_subscriptions_default_to_day_based_without_hours_or_times(): void
    {
        DB::table('subscriptions')->insert($this->row());

        $this->assertDatabaseHas('subscriptions', [
            'duration_unit_snapshot' => 'days',
            'duration_hours_snapshot' => null,
            'starts_at' => null,
            'ends_at' => null,
        ]);
    }

    public function test_unknown_duration_unit_snapshot_is_rejected_by_the_database(): void
    {
        $row = $this->row(['duration_unit_snapshot' => 'weeks']);

        $this->expectException(QueryException::class);

        DB::table('subscriptions')->insert($row);
    }

    public function test_unknown_status_is_rejected_by_the_database(): void
    {
        $row = $this->row(['status' => 'paused']);

        $this->expectException(QueryException::class);

        DB::table('subscriptions')->insert($row);
    }

    public function test_subscription_requires_an_existing_subscriber(): void
    {
        $row = $this->row(['subscriber_id' => 999999]);

        $this->expectException(QueryException::class);

        DB::table('subscriptions')->insert($row);
    }

    public function test_the_removed_hours_bundle_left_no_columns_or_table(): void
    {
        $this->assertFalse(Schema::hasColumn('plans', 'included_hours'));
        $this->assertFalse(Schema::hasColumn('subscriptions', 'included_minutes_snapshot'));
        $this->assertFalse(Schema::hasTable('subscription_usages'));
    }
}
