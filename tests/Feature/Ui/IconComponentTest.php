<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * <x-icon> (resources/views/components/icon.blade.php): inline, decorative SVG; an unknown
 * name fails loudly outside production so a typo can't ship unnoticed.
 */
class IconComponentTest extends TestCase
{
    public function test_known_icon_renders_a_decorative_svg(): void
    {
        $html = Blade::render('<x-icon name="trash" class="h-4 w-4" />');

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('h-4 w-4', $html);
    }

    public function test_unknown_icon_throws_outside_production(): void
    {
        $this->assertSame('testing', app()->environment());

        try {
            Blade::render('<x-icon name="does-not-exist" />');
            $this->fail('An unknown icon name rendered without an error.');
        } catch (ViewException|InvalidArgumentException $e) {
            // Blade wraps the error once per view layer (the rendered string, then the component).
            while ($e instanceof ViewException && $e->getPrevious() !== null) {
                $e = $e->getPrevious();
            }

            $this->assertInstanceOf(InvalidArgumentException::class, $e);
            $this->assertSame('Unknown icon [does-not-exist].', $e->getMessage());
        }
    }
}
