<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http\Response;

use App\TravelInsurance\Application\TravelInsuranceQuote;

final readonly class CalculateTravelInsuranceResponse implements \JsonSerializable
{
    private function __construct(
        public int $insuranceAmount,
        public string $currency,
        public int $tripDays,
        public float $dailyCoefficient,
        public float $totalCost,
        public float $totalCostRub,
        public float $exchangeRate,
        public string $exchangeRateDate,
    ) {
    }

    public static function fromQuote(TravelInsuranceQuote $quote): self
    {
        return new self(
            insuranceAmount: $quote->insuranceAmount,
            currency: $quote->currency,
            tripDays: $quote->tripDays,
            dailyCoefficient: $quote->dailyCoefficient,
            totalCost: $quote->totalCost,
            totalCostRub: $quote->totalCostRub,
            exchangeRate: $quote->exchangeRate,
            exchangeRateDate: $quote->exchangeRateDate->format('Y-m-d'),
        );
    }

    /**
     * @return array<string, int|float|string>
     */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}
