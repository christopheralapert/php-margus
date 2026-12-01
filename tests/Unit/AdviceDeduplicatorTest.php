<?php

namespace Tests\Unit;

use App\Services\Leaflet\AdviceDeduplicator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdviceDeduplicatorTest extends TestCase
{
    public static function advice(): array
    {
        return [
            'Estonian inflection' => [
                'Väldi tugevat füüsilist koormust esimese päevade jooksul.',
                'Väldi tugevat füüsilist koormust esimestel päevadel.',
                'Mine iga päev lühikesele jalutuskäigule.',
            ],
            'English reordered tokens and punctuation' => [
                'For the first few days, avoid strenuous exercise.',
                'AVOID  strenuous exercise for the first few days!',
                'Take a short walk each day.',
            ],
        ];
    }

    #[DataProvider('advice')]
    public function test_keeps_first_matching_advice_and_distinct_items(string $first, string $duplicate, string $distinct): void
    {
        $this->assertSame([$first, $distinct], AdviceDeduplicator::keepFirst([$first, $duplicate, $distinct], fn (string $text): string => $text));
    }
}
