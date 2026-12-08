<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureUserIsActiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_deactivated_during_session_is_logged_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $user->forceFill(['is_active' => false])->save();

        $response = $this->get('/dashboard');

        $response
            ->assertRedirect(route('login', absolute: false))
            ->assertSessionHas('status', 'Your account is inactive.');

        $this->assertGuest();
    }

    public function test_active_user_keeps_access(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_guest_can_view_public_page(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
    }
}
