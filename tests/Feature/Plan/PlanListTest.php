<?php

namespace Tests\Feature\Plan;

use App\Models\Plan;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlanListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $query
     */
    private function index(array $query = []): TestResponse
    {
        return $this->actingAs(User::factory()->employee()->create())
            ->get(route('plans.index', $query))
            ->assertOk()
            ->assertViewIs('plans.index');
    }

    /**
     * IDs of the plans listed on the page, in display order.
     *
     * @return list<int>
     */
    private function listedIds(TestResponse $response): array
    {
        return collect($response->viewData('plans')->items())->pluck('id')->all();
    }

    public function test_status_filter_lists_only_matching_plans(): void
    {
        $active = Plan::factory()->create(['name' => 'Alpha']);
        $inactive = Plan::factory()->inactive()->create(['name' => 'Beta']);

        $this->assertSame([$active->id], $this->listedIds($this->index(['status' => 'active'])));
        $this->assertSame([$inactive->id], $this->listedIds($this->index(['status' => 'inactive'])));
        $this->assertSame([$active->id, $inactive->id], $this->listedIds($this->index()));
    }

    public function test_invalid_status_redirects_to_index_with_error(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->get(route('plans.index', ['status' => 'foo']))
            ->assertRedirect(route('plans.index'))
            ->assertSessionHasErrors('status');
    }

    public function test_plans_are_ordered_by_name(): void
    {
        $silver = Plan::factory()->create(['name' => 'Silver']);
        $basic = Plan::factory()->create(['name' => 'Basic']);
        $gold = Plan::factory()->inactive()->create(['name' => 'Gold']);

        $this->assertSame([$basic->id, $gold->id, $silver->id], $this->listedIds($this->index()));
    }

    public function test_index_is_paginated_and_links_keep_the_status_filter(): void
    {
        $plans = Plan::factory()->count(PlanService::PER_PAGE + 1)->create();
        Plan::factory()->inactive()->create();

        $first = $this->index(['status' => 'active']);
        /** @var LengthAwarePaginator $page */
        $page = $first->viewData('plans');

        $this->assertSame(PlanService::PER_PAGE + 1, $page->total());
        $this->assertCount(PlanService::PER_PAGE, $page->items());

        $nextUrl = $page->url(2);
        parse_str((string) parse_url($nextUrl, PHP_URL_QUERY), $query);
        $this->assertSame(['status' => 'active', 'page' => '2'], $query);
        $first->assertSee($nextUrl);

        $second = $this->listedIds($this->index(['status' => 'active', 'page' => '2']));
        $this->assertCount(1, $second);
        $this->assertNotContains($second[0], $this->listedIds($first));
        $this->assertContains($second[0], $plans->modelKeys());
    }
}
