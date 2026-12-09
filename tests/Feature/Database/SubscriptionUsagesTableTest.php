<?php

namespace Tests\Feature\Database;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SubscriptionUsagesTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'subscription_id' => Subscription::factory()->active()->hourBundle()->create()->id,
            'used_on' => '2026-12-09',
            'minutes' => 90,
            'created_by' => User::factory()->create()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    public function test_table_has_the_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('subscription_usages', [
            'id',
            'subscription_id',
            'used_on',
            'minutes',
            'created_by',
            'created_at',
            'updated_at',
            'deleted_at',
            'deleted_by',
        ]));
    }

    public function test_valid_row_is_accepted(): void
    {
        DB::table('subscription_usages')->insert($this->row());

        $this->assertDatabaseHas('subscription_usages', ['minutes' => 90]);
    }

    public function test_usage_requires_an_existing_subscription(): void
    {
        $row = $this->row(['subscription_id' => 999999]);

        $this->expectException(QueryException::class);

        DB::table('subscription_usages')->insert($row);
    }
}
