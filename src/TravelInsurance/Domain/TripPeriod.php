<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain;

use App\TravelInsurance\Domain\Exception\InvalidTripPeriodException;

/**
 * Calendar period of a trip; both boundary days are insured.
 */
final readonly class TripPeriod
{
    public \DateTimeImmutable $startDate;
    public \DateTimeImmutable $endDate;

    public function __construct(\DateTimeImmutable $startDate, \DateTimeImmutable $endDate)
    {
        $this->startDate = self::toCalendarDay($startDate);
        $this->endDate = self::toCalendarDay($endDate);

        if ($this->endDate < $this->startDate) {
            throw InvalidTripPeriodException::endsBeforeStart($this->startDate, $this->endDate);
        }
    }

    public function days(): int
    {
        return (int) $this->startDate->diff($this->endDate)->days + 1;
    }

    /**
     * Drops time and timezone so that day counting is not affected by DST shifts.
     */
    private static function toCalendarDay(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d'), new \DateTimeZone('UTC'));
    }
}
