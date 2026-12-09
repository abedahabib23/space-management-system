<?php

namespace Tests\Feature\Database;

use App\Models\Plan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlansTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Raw Plan',
            'price' => '19.99',
            'duration_days' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    public function test_new_plans_default_to_active_without_freezing_features_or_hours(): void
    {
        DB::table('plans')->insert($this->row());

        $plan = Plan::where('name', 'Raw Plan')->firstOrFail();

        $this->assertTrue($plan->is_active);
        $this->assertSame(0, $plan->max_freeze_days);
        $this->assertNull($plan->features);
        $this->assertNull($plan->included_hours);
    }

    public function test_duplicate_name_is_rejected_by_the_database(): void
    {
        DB::table('plans')->insert($this->row());

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('plans')->insert($this->row(['price' => '5.00']));
    }

    public function test_name_differing_only_in_case_is_rejected_by_the_database(): void
    {
        DB::table('plans')->insert($this->row(['name' => 'Gold']));

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('plans')->insert($this->row(['name' => 'gold']));
    }

    public function test_price_reads_back_exactly(): void
    {
        DB::table('plans')->insert($this->row());

        $this->assertSame('19.99', Plan::where('name', 'Raw Plan')->firstOrFail()->price);
    }
}
