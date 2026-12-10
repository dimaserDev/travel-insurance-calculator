<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Domain;

use App\TravelInsurance\Domain\Exception\InvalidTripPeriodException;
use App\TravelInsurance\Domain\TripPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TripPeriodTest extends TestCase
{
    #[DataProvider('periods')]
    public function testCountsBothBoundaryDays(string $start, string $end, int $expectedDays): void
    {
        $period = new TripPeriod(new \DateTimeImmutable($start), new \DateTimeImmutable($end));

        self::assertSame($expectedDays, $period->days());
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function periods(): iterable
    {
        yield 'assignment example' => ['2025-10-01', '2025-10-03', 3];
        yield 'same-day trip' => ['2025-10-01', '2025-10-01', 1];
        yield 'leap year February' => ['2024-02-28', '2024-03-01', 3];
        yield 'across new year' => ['2025-12-31', '2026-01-01', 2];
    }

    public function testIgnoresTimeOfDayAndDaylightSavingShift(): void
    {
        // Europe/Berlin switches to summer time on 2025-03-30: the night is one hour shorter.
        $berlin = new \DateTimeZone('Europe/Berlin');
        $period = new TripPeriod(
            new \DateTimeImmutable('2025-03-29 23:00', $berlin),
            new \DateTimeImmutable('2025-03-31 00:30', $berlin),
        );

        self::assertSame(3, $period->days());
    }

    public function testRejectsEndBeforeStart(): void
    {
        $this->expectException(InvalidTripPeriodException::class);

        new TripPeriod(new \DateTimeImmutable('2025-10-03'), new \DateTimeImmutable('2025-10-01'));
    }
}
