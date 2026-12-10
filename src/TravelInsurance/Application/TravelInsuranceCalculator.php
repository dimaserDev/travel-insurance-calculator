<?php

declare(strict_types=1);

namespace App\TravelInsurance\Application;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRateProviderInterface;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;
use App\TravelInsurance\Domain\Exception\TripTooLongException;
use App\TravelInsurance\Domain\Exception\UnsupportedCurrencyException;
use App\TravelInsurance\Domain\Premium\PremiumFormulaInterface;
use App\TravelInsurance\Domain\SupportedCurrencies;
use App\TravelInsurance\Domain\TravelInsuranceQuote;
use App\TravelInsurance\Domain\TravelPolicyTerms;
use App\TravelInsurance\Domain\TripDurationLimit;
use Psr\Clock\ClockInterface;

/**
 * Use case: price a travel policy in its currency and in rubles at today's rate.
 * Orchestration only; the pricing and rounding rules live in the domain.
 */
final readonly class TravelInsuranceCalculator
{
    public function __construct(
        private SupportedCurrencies $supportedCurrencies,
        private TripDurationLimit $tripDurationLimit,
        private PremiumFormulaInterface $premiumFormula,
        private ExchangeRateProviderInterface $exchangeRateProvider,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws UnsupportedCurrencyException
     * @throws TripTooLongException
     * @throws ExchangeRateUnavailableException
     */
    public function calculate(TravelPolicyTerms $terms): TravelInsuranceQuote
    {
        $this->supportedCurrencies->assertSupported($terms->currency);
        $this->tripDurationLimit->assertAllowed($terms->tripPeriod);
        $premium = $this->premiumFormula->calculate($terms);
        $rate = $this->exchangeRateProvider->getRate($terms->currency, $this->clock->now());

        return TravelInsuranceQuote::price($terms, $premium, $rate);
    }
}
