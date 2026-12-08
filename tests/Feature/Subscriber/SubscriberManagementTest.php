<?php

namespace Tests\Feature\Subscriber;

use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SubscriberManagementTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string|null>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Ahmad Ali',
            'phone' => '0791234567',
            'email' => 'ahmad@example.com',
            'notes' => 'Prefers mornings.',
        ], $overrides);
    }

    private function staff(string $role): User
    {
        return User::factory()->{$role}()->create();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function staffRoles(): array
    {
        return [
            'admin' => ['admin'],
            'employee' => ['employee'],
        ];
    }

    // ---------------------------------------------------------------
    // Access for both roles
    // ---------------------------------------------------------------

    #[DataProvider('staffRoles')]
    public function test_staff_can_open_subscriber_pages(string $role): void
    {
        $user = $this->staff($role);
        $subscriber = Subscriber::factory()->create();

        $this->actingAs($user)->get(route('subscribers.index'))
            ->assertOk()->assertViewIs('subscribers.index')->assertSee($subscriber->phone);
        $this->actingAs($user)->get(route('subscribers.create'))
            ->assertOk()->assertViewIs('subscribers.create');
        $this->actingAs($user)->get(route('subscribers.show', $subscriber))
            ->assertOk()->assertViewIs('subscribers.show')->assertSee($subscriber->phone);
        $this->actingAs($user)->get(route('subscribers.edit', $subscriber))
            ->assertOk()->assertViewIs('subscribers.edit');
    }

    #[DataProvider('staffRoles')]
    public function test_staff_can_create_subscriber(string $role): void
    {
        $this->actingAs($this->staff($role))
            ->post(route('subscribers.store'), $this->validPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.index'))
            ->assertSessionHas('success', 'Subscriber Created Successfully');

        $subscriber = Subscriber::where('phone', '0791234567')->firstOrFail();

        $this->assertSame('Ahmad Ali', $subscriber->full_name);
        $this->assertSame('ahmad@example.com', $subscriber->email);
        $this->assertSame('Prefers mornings.', $subscriber->notes);
        $this->assertTrue($subscriber->is_active);
    }

    #[DataProvider('staffRoles')]
    public function test_staff_can_update_subscriber(string $role): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->actingAs($this->staff($role))
            ->put(route('subscribers.update', $subscriber), $this->validPayload([
                'full_name' => 'Updated Name',
                'phone' => '0780000001',
                'email' => 'updated@example.com',
                'notes' => null,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.index'))
            ->assertSessionHas('success', 'Subscriber Updated Successfully');

        $subscriber->refresh();

        $this->assertSame('Updated Name', $subscriber->full_name);
        $this->assertSame('0780000001', $subscriber->phone);
        $this->assertSame('updated@example.com', $subscriber->email);
        $this->assertNull($subscriber->notes);
    }

    // ---------------------------------------------------------------
    // Store: normalization, uniqueness, validation
    // ---------------------------------------------------------------

    #[DataProvider('formattedPhones')]
    public function test_phone_is_stored_normalized(string $input, string $stored): void
    {
        $this->actingAs($this->staff('employee'))
            ->post(route('subscribers.store'), $this->validPayload(['phone' => $input]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.index'));

        $this->assertDatabaseHas('subscribers', ['full_name' => 'Ahmad Ali', 'phone' => $stored]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function formattedPhones(): array
    {
        return [
            'spaces' => ['0791 234 567', '0791234567'],
            'international with brackets and dash' => ['+962 (79) 123-4567', '+962791234567'],
        ];
    }

    #[DataProvider('duplicatePhoneFormats')]
    public function test_duplicate_phone_is_refused_in_any_format(string $phone): void
    {
        Subscriber::factory()->create(['phone' => '0791234567']);

        $this->actingAs($this->staff('employee'))
            ->from(route('subscribers.create'))
            ->post(route('subscribers.store'), $this->validPayload(['phone' => $phone]))
            ->assertSessionHasErrors('phone')
            ->assertRedirect(route('subscribers.create'));

        $this->assertSame(1, Subscriber::count());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function duplicatePhoneFormats(): array
    {
        return [
            'identical' => ['0791234567'],
            'spaces' => ['0791 234 567'],
            'dashes' => ['0791-234-567'],
            'dots' => ['0791.234.567'],
            'brackets' => ['(0791)234567'],
        ];
    }

    #[DataProvider('invalidSubscriberPayloads')]
    public function test_create_validates_input(array $overrides, string $errorField): void
    {
        Subscriber::factory()->create(['phone' => '0780000000', 'email' => 'taken@example.com']);

        $this->actingAs($this->staff('employee'))
            ->from(route('subscribers.create'))
            ->post(route('subscribers.store'), $this->validPayload($overrides))
            ->assertSessionHasErrors($errorField)
            ->assertRedirect(route('subscribers.create'));

        $this->assertSame(1, Subscriber::count());
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidSubscriberPayloads(): array
    {
        return [
            'missing name' => [['full_name' => ''], 'full_name'],
            'missing phone' => [['phone' => ''], 'phone'],
            'phone with letters' => [['phone' => '0791abc567'], 'phone'],
            'phone with double plus' => [['phone' => '++0791234567'], 'phone'],
            'phone with more than 15 digits' => [['phone' => '0791234567890123'], 'phone'],
            'invalid email' => [['email' => 'not-an-email'], 'email'],
            'duplicate email' => [['email' => 'taken@example.com'], 'email'],
            'duplicate email in other case' => [['email' => ' TAKEN@Example.com '], 'email'],
        ];
    }

    public function test_email_is_stored_lowercase_on_create_and_update(): void
    {
        $user = $this->staff('employee');

        $this->actingAs($user)
            ->post(route('subscribers.store'), $this->validPayload(['email' => ' Ahmad@Example.COM ']))
            ->assertSessionHasNoErrors();

        $subscriber = Subscriber::firstOrFail();
        $this->assertSame('ahmad@example.com', $subscriber->email);

        $this->actingAs($user)
            ->put(route('subscribers.update', $subscriber), $this->validPayload(['email' => 'New.Address@Example.com']))
            ->assertSessionHasNoErrors();

        $this->assertSame('new.address@example.com', $subscriber->fresh()->email);
    }

    public function test_subscribers_without_email_are_allowed(): void
    {
        $user = $this->staff('employee');

        $this->actingAs($user)
            ->post(route('subscribers.store'), $this->validPayload(['phone' => '0791111111', 'email' => '']))
            ->assertSessionHasNoErrors();
        $this->actingAs($user)
            ->post(route('subscribers.store'), $this->validPayload(['phone' => '0792222222', 'email' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Subscriber::whereNull('email')->count());
    }

    public function test_store_ignores_active_status_input(): void
    {
        $this->actingAs($this->staff('admin'))
            ->post(route('subscribers.store'), $this->validPayload(['is_active' => '0']))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Subscriber::where('phone', '0791234567')->firstOrFail()->is_active);
    }

    // ---------------------------------------------------------------
    // Update
    // ---------------------------------------------------------------

    public function test_update_accepts_own_phone_and_email(): void
    {
        $subscriber = Subscriber::factory()->create(['phone' => '0791234567', 'email' => 'own@example.com']);

        $this->actingAs($this->staff('employee'))
            ->put(route('subscribers.update', $subscriber), $this->validPayload([
                'full_name' => 'Renamed',
                'phone' => '0791 234 567',
                'email' => 'own@example.com',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('subscribers.index'));

        $subscriber->refresh();

        $this->assertSame('Renamed', $subscriber->full_name);
        $this->assertSame('0791234567', $subscriber->phone);
    }

    public function test_update_refuses_another_subscribers_phone(): void
    {
        Subscriber::factory()->create(['phone' => '0781234567']);
        $subscriber = Subscriber::factory()->create(['phone' => '0791234567']);

        $this->actingAs($this->staff('employee'))
            ->from(route('subscribers.edit', $subscriber))
            ->put(route('subscribers.update', $subscriber), $this->validPayload(['phone' => '0781-234-567']))
            ->assertSessionHasErrors('phone')
            ->assertRedirect(route('subscribers.edit', $subscriber));

        $this->assertSame('0791234567', $subscriber->fresh()->phone);
    }

    public function test_update_ignores_active_status_input(): void
    {
        $subscriber = Subscriber::factory()->inactive()->create();

        $this->actingAs($this->staff('admin'))
            ->put(route('subscribers.update', $subscriber), $this->validPayload(['is_active' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertFalse($subscriber->fresh()->is_active);
    }

    // ---------------------------------------------------------------
    // Activate / deactivate
    // ---------------------------------------------------------------

    public function test_admin_can_deactivate_and_activate_subscriber(): void
    {
        $admin = $this->staff('admin');
        $subscriber = Subscriber::factory()->create();

        $this->actingAs($admin)
            ->patch(route('subscribers.deactivate', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHas('success', 'Subscriber Deactivated Successfully');
        $this->assertFalse($subscriber->fresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('subscribers.activate', $subscriber))
            ->assertRedirect(route('subscribers.show', $subscriber))
            ->assertSessionHas('success', 'Subscriber Activated Successfully');
        $this->assertTrue($subscriber->fresh()->is_active);
    }

    public function test_employee_can_not_activate_or_deactivate_subscriber(): void
    {
        $employee = $this->staff('employee');
        $active = Subscriber::factory()->create();
        $inactive = Subscriber::factory()->inactive()->create();

        $this->actingAs($employee)->patch(route('subscribers.deactivate', $active))->assertForbidden();
        $this->actingAs($employee)->patch(route('subscribers.activate', $inactive))->assertForbidden();

        $this->assertTrue($active->fresh()->is_active);
        $this->assertFalse($inactive->fresh()->is_active);
    }

    public function test_admin_sees_only_the_applicable_toggle_button(): void
    {
        $admin = $this->staff('admin');
        $active = Subscriber::factory()->create();
        $inactive = Subscriber::factory()->inactive()->create();

        $this->actingAs($admin)->get(route('subscribers.show', $active))
            ->assertOk()
            ->assertSee(route('subscribers.deactivate', $active))
            ->assertDontSee(route('subscribers.activate', $active));

        $this->actingAs($admin)->get(route('subscribers.show', $inactive))
            ->assertOk()
            ->assertSee(route('subscribers.activate', $inactive))
            ->assertDontSee(route('subscribers.deactivate', $inactive));
    }

    public function test_employee_sees_no_toggle_button(): void
    {
        $employee = $this->staff('employee');

        foreach ([Subscriber::factory()->create(), Subscriber::factory()->inactive()->create()] as $subscriber) {
            $this->actingAs($employee)->get(route('subscribers.show', $subscriber))
                ->assertOk()
                ->assertDontSee(route('subscribers.activate', $subscriber))
                ->assertDontSee(route('subscribers.deactivate', $subscriber));
        }
    }

    // ---------------------------------------------------------------
    // Guests, unknown records, page content
    // ---------------------------------------------------------------

    #[DataProvider('subscriberRoutes')]
    public function test_guest_is_redirected_to_login(string $method, string $uri): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->call($method, str_replace('{id}', (string) $subscriber->id, $uri), $this->validPayload(['phone' => '0780000009']))
            ->assertRedirect(route('login'));

        $this->assertSame(1, Subscriber::count());
        $this->assertSame($subscriber->phone, $subscriber->fresh()->phone);
        $this->assertTrue($subscriber->fresh()->is_active);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function subscriberRoutes(): array
    {
        return [
            'index' => ['GET', '/subscribers'],
            'create' => ['GET', '/subscribers/create'],
            'store' => ['POST', '/subscribers'],
            'show' => ['GET', '/subscribers/{id}'],
            'edit' => ['GET', '/subscribers/{id}/edit'],
            'update' => ['PUT', '/subscribers/{id}'],
            'activate' => ['PATCH', '/subscribers/{id}/activate'],
            'deactivate' => ['PATCH', '/subscribers/{id}/deactivate'],
        ];
    }

    #[DataProvider('unknownSubscriberRoutes')]
    public function test_unknown_subscriber_returns_not_found(string $method, string $uri): void
    {
        $this->actingAs($this->staff('admin'))
            ->call($method, $uri, $this->validPayload())
            ->assertNotFound();

        $this->assertSame(0, Subscriber::count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownSubscriberRoutes(): array
    {
        return [
            'show' => ['GET', '/subscribers/999999'],
            'edit' => ['GET', '/subscribers/999999/edit'],
            'update' => ['PUT', '/subscribers/999999'],
            'activate' => ['PATCH', '/subscribers/999999/activate'],
        ];
    }

    public function test_detail_page_shows_empty_subscriptions_and_payments(): void
    {
        $subscriber = Subscriber::factory()->create();

        $this->actingAs($this->staff('employee'))
            ->get(route('subscribers.show', $subscriber))
            ->assertOk()
            ->assertSee('No subscriptions yet.')
            ->assertSee('No payments yet.');
    }

    #[DataProvider('staffRoles')]
    public function test_subscribers_link_is_shown_to_staff(string $role): void
    {
        $this->actingAs($this->staff($role))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('subscribers.index'));
    }
}
