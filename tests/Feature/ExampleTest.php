<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_opens_the_login_page_for_guests(): void
    {
        $this->get('/')->assertRedirect('/login');

        $this->followingRedirects()->get('/')->assertOk()->assertSee(__('Sign in'));
    }

    public function test_root_sends_signed_in_users_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->followingRedirects()
            ->get('/')
            ->assertOk()
            ->assertSee(__('Dashboard'));
    }
}
