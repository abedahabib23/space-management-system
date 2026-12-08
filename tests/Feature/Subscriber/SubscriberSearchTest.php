<?php

namespace Tests\Feature\Subscriber;

use App\Models\Subscriber;
use App\Models\User;
use App\Services\SubscriberService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SubscriberSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $query
     */
    private function index(array $query = []): TestResponse
    {
        return $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscribers.index', $query))
            ->assertOk()
            ->assertViewIs('subscribers.index');
    }

    /**
     * IDs of the subscribers listed on the page, sorted ascending.
     *
     * @return list<int>
     */
    private function listedIds(TestResponse $response): array
    {
        return collect($response->viewData('subscribers')->items())->pluck('id')->sort()->values()->all();
    }

    public function test_name_search_is_case_insensitive(): void
    {
        $ahmad = Subscriber::factory()->create(['full_name' => 'Ahmad Ali', 'phone' => '0791111111']);
        Subscriber::factory()->create(['full_name' => 'Sara Khalil', 'phone' => '0792222222']);

        $this->assertSame([$ahmad->id], $this->listedIds($this->index(['search' => 'ahmad'])));
        $this->assertSame([$ahmad->id], $this->listedIds($this->index(['search' => 'AHMAD'])));
    }

    public function test_phone_search_ignores_formatting_in_the_term(): void
    {
        $match = Subscriber::factory()->create(['full_name' => 'Ahmad Ali', 'phone' => '0791234567']);
        Subscriber::factory()->create(['full_name' => 'Sara Khalil', 'phone' => '0780000000']);

        $this->assertSame([$match->id], $this->listedIds($this->index(['search' => '0791 234'])));
    }

    public function test_like_wildcards_in_the_search_are_matched_literally(): void
    {
        $underscore = Subscriber::factory()->create(['full_name' => 'a_b', 'phone' => '0791111111']);
        Subscriber::factory()->create(['full_name' => 'axb', 'phone' => '0792222222']);
        Subscriber::factory()->create(['full_name' => 'Ahmad Ali', 'phone' => '0793333333']);

        $this->assertSame([], $this->listedIds($this->index(['search' => '%'])));
        $this->assertSame([$underscore->id], $this->listedIds($this->index(['search' => 'a_b'])));
    }

    public function test_status_filter_lists_only_matching_subscribers(): void
    {
        $active = Subscriber::factory()->create();
        $inactive = Subscriber::factory()->inactive()->create();

        $this->assertSame([$active->id], $this->listedIds($this->index(['status' => 'active'])));
        $this->assertSame([$inactive->id], $this->listedIds($this->index(['status' => 'inactive'])));
        $this->assertSame([$active->id, $inactive->id], $this->listedIds($this->index()));
    }

    public function test_status_filter_applies_to_every_search_branch(): void
    {
        // A numeric term searches both name and phone; an inactive name match must not leak through the OR.
        $activeByName = Subscriber::factory()->create(['full_name' => 'Ahmad Ali', 'phone' => '0781111111']);
        Subscriber::factory()->inactive()->create(['full_name' => 'Ahmad Inactive', 'phone' => '0782222222']);
        $activeByPhone = Subscriber::factory()->create(['full_name' => 'Sara Khalil', 'phone' => '0791000001']);
        Subscriber::factory()->inactive()->create(['full_name' => 'Unit 0791', 'phone' => '0783333333']);
        Subscriber::factory()->inactive()->create(['full_name' => 'Omar Said', 'phone' => '0791000002']);

        $this->assertSame(
            [$activeByName->id],
            $this->listedIds($this->index(['search' => 'ahmad', 'status' => 'active']))
        );
        $this->assertSame(
            [$activeByPhone->id],
            $this->listedIds($this->index(['search' => '0791', 'status' => 'active']))
        );
    }

    public function test_index_is_paginated_newest_first_and_links_keep_the_filters(): void
    {
        $oldest = Subscriber::factory()->create(['full_name' => 'Member Oldest']);
        Subscriber::factory()->count(SubscriberService::PER_PAGE - 1)->create(['full_name' => 'Member']);
        $newest = Subscriber::factory()->create(['full_name' => 'Member Newest']);
        Subscriber::factory()->inactive()->create(['full_name' => 'Member Inactive']);
        Subscriber::factory()->create(['full_name' => 'Not Listed']);

        $filters = ['search' => 'member', 'status' => 'active'];

        $first = $this->index($filters);
        /** @var LengthAwarePaginator $page */
        $page = $first->viewData('subscribers');

        $this->assertSame(SubscriberService::PER_PAGE + 1, $page->total());
        $this->assertCount(SubscriberService::PER_PAGE, $page->items());
        $this->assertSame($newest->id, $page->items()[0]->id);
        $this->assertNotContains($oldest->id, $this->listedIds($first));

        $nextUrl = $page->url(2);
        parse_str((string) parse_url($nextUrl, PHP_URL_QUERY), $query);
        $this->assertSame(['search' => 'member', 'status' => 'active', 'page' => '2'], $query);
        $first->assertSee($nextUrl);

        $this->assertSame([$oldest->id], $this->listedIds($this->index([...$filters, 'page' => '2'])));
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_redirect_to_index_with_error(array $query, string $errorField): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->get(route('subscribers.index', $query))
            ->assertRedirect(route('subscribers.index'))
            ->assertSessionHasErrors($errorField);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidFilters(): array
    {
        return [
            'unknown status' => [['status' => 'foo'], 'status'],
            'search longer than 100 characters' => [['search' => str_repeat('a', 101)], 'search'],
        ];
    }
}
