<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain;

/**
 * What the customer asks to insure: the sum insured, the trip and the policy currency.
 */
final readonly class TravelPolicyTerms
{
    public function __construct(
        public int $insuranceAmount,
        public TripPeriod $tripPeriod,
        public string $currency,
    ) {
    }
}
