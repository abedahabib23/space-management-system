<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Model route parameters only match numeric ids (routes/web.php), so a text id is a 404
 * instead of reaching the query, where PostgreSQL would fail on the integer cast (500).
 */
class NumericRouteIdsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('nonNumericRoutes')]
    public function test_non_numeric_id_returns_not_found(string $method, string $uri): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->call($method, $uri)
            ->assertNotFound();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function nonNumericRoutes(): array
    {
        return [
            'subscriber show' => ['GET', '/subscribers/abc'],
            'subscriber edit' => ['GET', '/subscribers/abc/edit'],
            'subscriber deactivate' => ['PATCH', '/subscribers/abc/deactivate'],
            'staff deactivate' => ['PATCH', '/staff/abc/deactivate'],
            'staff activate' => ['PATCH', '/staff/abc/activate'],
            'subscription cancel' => ['PATCH', '/subscriptions/abc/cancel'],
            'subscription create' => ['GET', '/subscribers/abc/subscriptions/create'],
            'subscription store' => ['POST', '/subscribers/abc/subscriptions'],
            'payment store' => ['POST', '/subscriptions/abc/payments'],
            'payment void' => ['PATCH', '/payments/abc/void'],
            'freeze store' => ['POST', '/subscriptions/abc/freezes'],
            'freeze unfreeze' => ['PATCH', '/freezes/abc/unfreeze'],
            'subscription renew' => ['POST', '/subscriptions/abc/renew'],
            'subscriber destroy' => ['DELETE', '/subscribers/abc'],
            'subscriber restore' => ['PATCH', '/subscribers/abc/restore'],
            'plan destroy' => ['DELETE', '/plans/abc'],
            'plan restore' => ['PATCH', '/plans/abc/restore'],
            'staff destroy' => ['DELETE', '/staff/abc'],
            'staff restore' => ['PATCH', '/staff/abc/restore'],
            'payment collect' => ['POST', '/subscribers/abc/payments'],
        ];
    }
}
