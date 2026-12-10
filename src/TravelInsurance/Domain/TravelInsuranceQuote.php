<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain;

use App\TravelInsurance\Domain\Premium\Premium;

/**
 * Final, rounded cost of a travel policy in its currency and in rubles.
 */
final readonly class TravelInsuranceQuote
{
    private const int MONEY_PRECISION = 2;
    private const int RATE_PRECISION = 4;

    private function __construct(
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

    public static function price(TravelPolicyTerms $terms, Premium $premium, ExchangeRate $rate): self
    {
        if ($rate->currency !== $terms->currency) {
            throw new \InvalidArgumentException(\sprintf('Cannot price a %s policy with a %s rate.', $terms->currency, $rate->currency));
        }

        $totalCost = round($premium->amount, self::MONEY_PRECISION);
        $exchangeRate = round($rate->rubPerUnit, self::RATE_PRECISION);

        return new self(
            insuranceAmount: $terms->insuranceAmount,
            currency: $terms->currency,
            tripDays: $premium->tripDays,
            dailyCoefficient: $premium->dailyCoefficient,
            totalCost: $totalCost,
            // The customer sees the rounded cost and rate, so rubles are derived from exactly those numbers.
            totalCostRub: round($totalCost * $exchangeRate, self::MONEY_PRECISION),
            exchangeRate: $exchangeRate,
            exchangeRateDate: $rate->date,
        );
    }
}
