<?php

declare(strict_types=1);

namespace App\TravelInsurance\Application;

/**
 * Final, rounded cost of a travel policy.
 */
final readonly class TravelInsuranceQuote
{
    public function __construct(
        public int $insuranceAmount,
        public string $currency,
        public int $tripDays,
        public float $dailyCoefficient,
        public float $totalCost,
        public float $totalCostRub,
        public float $exchangeRate,
        public \DateTimeImmutable $exchangeRateDate,
    ) {
    }
}
