<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain;

use App\TravelInsurance\Domain\Exception\TripTooLongException;

/**
 * Longest trip a single policy can cover. The only source of truth for trip length validation.
 */
final readonly class TripDurationLimit
{
    public function __construct(
        private int $maxDays,
    ) {
        if ($maxDays < 1) {
            throw new \InvalidArgumentException(\sprintf('Maximum trip duration must be at least 1 day, %d given.', $maxDays));
        }
    }

    public function allows(TripPeriod $tripPeriod): bool
    {
        return $tripPeriod->days() <= $this->maxDays;
    }

    /**
     * @throws TripTooLongException
     */
    public function assertAllowed(TripPeriod $tripPeriod): void
    {
        if (!$this->allows($tripPeriod)) {
            throw TripTooLongException::forDays($tripPeriod->days(), $this->maxDays);
        }
    }

    public function maxDays(): int
    {
        return $this->maxDays;
    }
}
