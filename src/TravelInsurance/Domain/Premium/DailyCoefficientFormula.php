<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain\Premium;

use App\TravelInsurance\Domain\DailyCoefficientTable;
use App\TravelInsurance\Domain\TravelPolicyTerms;

/**
 * Premium = daily coefficient (by insurance amount) x trip days.
 */
final readonly class DailyCoefficientFormula implements PremiumFormulaInterface
{
    public function __construct(
        private DailyCoefficientTable $coefficients,
    ) {
    }

    public function calculate(TravelPolicyTerms $terms): Premium
    {
        $dailyCoefficient = $this->coefficients->coefficientFor($terms->insuranceAmount);
        $tripDays = $terms->tripPeriod->days();

        return new Premium($dailyCoefficient * $tripDays, $dailyCoefficient, $tripDays);
    }
}
