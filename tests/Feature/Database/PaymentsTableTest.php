<?php

namespace Tests\Feature\Database;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentsTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'subscription_id' => Subscription::factory()->create()->id,
            'recorded_by' => User::factory()->create()->id,
            'amount' => '25.00',
            'paid_on' => '2026-12-09',
            'method' => 'cash',
            'form_token' => (string) Str::uuid(),
            'status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    public function test_table_has_the_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('payments', [
            'id',
            'subscription_id',
            'amount',
            'paid_on',
            'method',
            'reference',
            'form_token',
            'status',
            'recorded_by',
            'voided_by',
            'voided_at',
            'void_reason',
            'created_at',
            'updated_at',
        ]));
    }

    public function test_form_token_is_unique(): void
    {
        $token = (string) Str::uuid();
        DB::table('payments')->insert($this->row(['form_token' => $token]));
        $duplicate = $this->row(['form_token' => $token]);

        $this->expectException(QueryException::class);

        DB::table('payments')->insert($duplicate);
    }

    public function test_payment_requires_an_existing_subscription(): void
    {
        $row = $this->row(['subscription_id' => 999999]);

        $this->expectException(QueryException::class);

        DB::table('payments')->insert($row);
    }
}
