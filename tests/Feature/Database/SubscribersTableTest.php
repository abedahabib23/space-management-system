<?php

namespace Tests\Feature\Database;

use App\Models\Subscriber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubscribersTableTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Raw Subscriber',
            'phone' => '0791234567',
            'email' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);
    }

    public function test_duplicate_phone_is_rejected_by_the_database(): void
    {
        DB::table('subscribers')->insert($this->row());

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('subscribers')->insert($this->row(['full_name' => 'Other']));
    }

    public function test_duplicate_email_is_rejected_by_the_database(): void
    {
        DB::table('subscribers')->insert($this->row(['email' => 'same@example.com']));

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('subscribers')->insert($this->row(['phone' => '0780000000', 'email' => 'same@example.com']));
    }

    public function test_several_subscribers_may_have_no_email(): void
    {
        DB::table('subscribers')->insert($this->row(['phone' => '0791111111']));
        DB::table('subscribers')->insert($this->row(['phone' => '0792222222']));

        $this->assertSame(2, DB::table('subscribers')->whereNull('email')->count());
    }

    public function test_new_subscribers_default_to_active(): void
    {
        DB::table('subscribers')->insert($this->row());

        $this->assertTrue(Subscriber::where('phone', '0791234567')->firstOrFail()->is_active);
    }
}
