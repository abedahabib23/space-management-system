<?php

namespace Tests\Unit\Subscriber;

use App\Models\Subscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SubscriberPhoneNormalizationTest extends TestCase
{
    #[DataProvider('phones')]
    public function test_normalize_phone(string $input, string $expected): void
    {
        $this->assertSame($expected, Subscriber::normalizePhone($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function phones(): array
    {
        return [
            'clean input unchanged' => ['0791234567', '0791234567'],
            'spaces removed' => ['0791 234 567', '0791234567'],
            'dashes removed' => ['0791-234-567', '0791234567'],
            'dots removed' => ['0791.234.567', '0791234567'],
            'brackets removed' => ['(0791)234567', '0791234567'],
            'leading plus kept' => ['+962 (79) 123-4567', '+962791234567'],
            'letters kept' => ['07a91234567', '07a91234567'],
            'surrounding whitespace trimmed' => ["  \t0791234567\n ", '0791234567'],
        ];
    }
}
