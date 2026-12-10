<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain\Premium;

/**
 * Unrounded policy cost in the policy currency and the factors it was built from.
 */
final readonly class Premium
{
    public function __construct(
        public float $amount,
        public float $dailyCoefficient,
        public int $tripDays,
    ) {
    }
}
