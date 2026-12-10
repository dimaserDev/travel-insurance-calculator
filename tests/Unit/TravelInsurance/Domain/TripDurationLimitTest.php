<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Domain;

use App\TravelInsurance\Domain\Exception\TripTooLongException;
use App\TravelInsurance\Domain\TripDurationLimit;
use App\TravelInsurance\Domain\TripPeriod;
use PHPUnit\Framework\TestCase;

final class TripDurationLimitTest extends TestCase
{
    public function testAllowsTripOfExactlyMaxDays(): void
    {
        $limit = new TripDurationLimit(3);
        $threeDays = self::period('2025-10-01', '2025-10-03');

        self::assertTrue($limit->allows($threeDays));
        $limit->assertAllowed($threeDays);
    }

    public function testRejectsTripOneDayLongerThanMax(): void
    {
        $limit = new TripDurationLimit(3);
        $fourDays = self::period('2025-10-01', '2025-10-04');

        self::assertFalse($limit->allows($fourDays));

        $this->expectException(TripTooLongException::class);
        $limit->assertAllowed($fourDays);
    }

    public function testRejectsLimitBelowOneDay(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new TripDurationLimit(0);
    }

    private static function period(string $start, string $end): TripPeriod
    {
        return new TripPeriod(new \DateTimeImmutable($start), new \DateTimeImmutable($end));
    }
}
