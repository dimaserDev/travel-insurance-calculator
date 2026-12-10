<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain\Premium;

use App\TravelInsurance\Domain\TravelPolicyTerms;

/**
 * Pricing rule of a travel policy. New factors (age, sport, region...) come as new
 * implementations or decorators, so the calculator does not change.
 */
interface PremiumFormulaInterface
{
    public function calculate(TravelPolicyTerms $terms): Premium;
}
