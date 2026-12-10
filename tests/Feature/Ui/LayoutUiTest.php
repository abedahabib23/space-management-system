<?php

namespace Tests\Feature\Ui;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The app layout (resources/views/layouts/app.blade.php): flash messages and default-bag
 * validation errors become hidden toast elements, and the dialog labels are passed to
 * resources/js/ui.js as window.BayyaraUi in the page's language.
 */
class LayoutUiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function subscriberPayload(): array
    {
        return ['full_name' => 'Ahmad Ali', 'phone' => '0791234567', 'email' => 'ahmad@example.com'];
    }

    /**
     * @return array<string, mixed>
     */
    private function dialogLabels(TestResponse $response): array
    {
        $this->assertSame(
            1,
            preg_match('/window\.BayyaraUi = \{ text: (\{.*?\}) \};/', $response->getContent(), $match),
            'window.BayyaraUi is not set in the layout.'
        );

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_success_flash_becomes_a_success_toast(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->followingRedirects()
            ->post(route('subscribers.store'), $this->subscriberPayload())
            ->assertOk()
            ->assertSee('<div data-toast="success" role="status" hidden>Subscriber Created Successfully</div>', false)
            ->assertDontSee('data-toast="error"', false);
    }

    public function test_success_toast_is_translated_to_arabic(): void
    {
        $this->withCookie('locale', 'ar')
            ->actingAs(User::factory()->employee()->create())
            ->followingRedirects()
            ->post(route('subscribers.store'), $this->subscriberPayload())
            ->assertOk()
            ->assertSee('<div data-toast="success" role="status" hidden>تمت إضافة المشترك بنجاح</div>', false);
    }

    public function test_validation_error_in_the_default_bag_becomes_an_error_toast(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->from(route('subscribers.create'))
            ->followingRedirects()
            ->post(route('subscribers.store'), [])
            ->assertOk()
            ->assertSee('<div data-toast="error" hidden>Some details need your attention.</div>', false)
            ->assertDontSee('data-toast="success"', false);
    }

    public function test_page_without_flash_or_errors_has_no_toast(): void
    {
        $this->actingAs(User::factory()->employee()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-toast', false);
    }

    public function test_layout_passes_the_dialog_labels_in_english(): void
    {
        $response = $this->actingAs(User::factory()->employee()->create())->get(route('dashboard'))->assertOk();

        $this->assertSame(['confirm' => 'Confirm', 'cancel' => 'Go back'], $this->dialogLabels($response));
    }

    public function test_layout_passes_the_dialog_labels_in_arabic(): void
    {
        $response = $this->withCookie('locale', 'ar')
            ->actingAs(User::factory()->employee()->create())
            ->get(route('dashboard'))
            ->assertOk();

        $this->assertSame(['confirm' => 'تأكيد', 'cancel' => 'تراجع'], $this->dialogLabels($response));
    }
}
