<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Arabic / English interface. The suite runs in English (phpunit.xml APP_LOCALE=en);
 * these tests switch the app to the production default, Arabic.
 */
class LocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('ar');
    }

    public function test_pages_open_in_arabic_right_to_left_by_default(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('تسجيل الدخول')
            ->assertSee(route('locale.update'));
    }

    public function test_the_language_cookie_switches_pages_to_english(): void
    {
        $this->withCookie('locale', 'en')
            ->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Sign in');
    }

    public function test_an_unsupported_language_cookie_is_ignored(): void
    {
        $this->withCookie('locale', 'fr')
            ->get(route('login'))
            ->assertSee('<html lang="ar" dir="rtl">', false);
    }

    public function test_switching_language_remembers_it_and_returns_to_the_same_page(): void
    {
        $this->from(route('login'))
            ->post(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect(route('login'))
            ->assertCookie('locale', 'en');
    }

    public function test_switching_to_an_unsupported_language_is_rejected(): void
    {
        $this->from(route('login'))
            ->post(route('locale.update'), ['locale' => 'fr'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('locale')
            ->assertCookieMissing('locale');
    }

    public function test_staff_pages_offer_the_switch(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('locale.update'))
            ->assertSee('English');
    }

    public function test_validation_errors_and_field_names_are_in_arabic(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->from(route('plans.create'))
            ->post(route('plans.store'), ['name' => '', 'price' => '10', 'duration_days' => '30', 'max_freeze_days' => '40'])
            ->assertSessionHasErrors([
                'name' => 'حقل الاسم مطلوب.',
                'max_freeze_days' => 'يجب ألا تزيد قيمة أقصى أيام التجميد على 30.',
            ]);
    }

    public function test_success_messages_and_day_counts_are_in_arabic(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->followingRedirects()
            ->post(route('plans.store'), ['name' => 'Monthly', 'price' => '45', 'duration_days' => '30', 'max_freeze_days' => '7'])
            ->assertOk()
            ->assertSee('تمت إضافة الخطة بنجاح')
            ->assertSee('30 يومًا')
            ->assertSee('تجميد حتى 7 أيام');

        $this->assertSame(1, Plan::count());
    }
}
