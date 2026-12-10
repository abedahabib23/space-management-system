<?php

namespace Tests\Unit\Plan;

use App\Enums\PlanDurationUnit;
use App\Models\Plan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Plan::durationLabel() (D-33): ":count hours" for an hourly plan, ":count days" otherwise,
 * with the Arabic plural forms (six of them in lang/ar.json).
 */
class PlanDurationLabelTest extends TestCase
{
    #[DataProvider('labels')]
    public function test_duration_label_uses_the_plans_unit_and_the_plural_of_the_locale(string $locale, PlanDurationUnit $unit, int $amount, string $expected): void
    {
        app()->setLocale($locale);

        $plan = new Plan($unit === PlanDurationUnit::Hours
            ? ['duration_unit' => $unit, 'duration_hours' => $amount, 'duration_days' => 1]
            : ['duration_unit' => $unit, 'duration_days' => $amount]);

        $this->assertSame($expected, $plan->durationLabel());
    }

    /**
     * @return array<string, array{string, PlanDurationUnit, int, string}>
     */
    public static function labels(): array
    {
        return [
            'one hour' => ['en', PlanDurationUnit::Hours, 1, '1 hour'],
            'hours' => ['en', PlanDurationUnit::Hours, 2, '2 hours'],
            'days' => ['en', PlanDurationUnit::Days, 30, '30 days'],
            'one day' => ['en', PlanDurationUnit::Days, 1, '1 day'],
            'arabic one hour' => ['ar', PlanDurationUnit::Hours, 1, 'ساعة واحدة'],
            'arabic two hours (dual)' => ['ar', PlanDurationUnit::Hours, 2, 'ساعتان'],
            'arabic three hours' => ['ar', PlanDurationUnit::Hours, 3, '3 ساعات'],
            'arabic ten hours' => ['ar', PlanDurationUnit::Hours, 10, '10 ساعات'],
            'arabic eleven hours' => ['ar', PlanDurationUnit::Hours, 11, '11 ساعة'],
            'arabic twelve hours' => ['ar', PlanDurationUnit::Hours, 12, '12 ساعة'],
            'arabic thirty days' => ['ar', PlanDurationUnit::Days, 30, '30 يومًا'],
        ];
    }
}
