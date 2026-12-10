<?php

declare(strict_types=1);

namespace App\TravelInsurance\Application;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRateProviderInterface;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;
use App\TravelInsurance\Domain\Exception\UnsupportedCurrencyException;
use App\TravelInsurance\Domain\Premium\PremiumFormulaInterface;
use App\TravelInsurance\Domain\SupportedCurrencies;
use App\TravelInsurance\Domain\TravelPolicyTerms;
use Psr\Clock\ClockInterface;

/**
 * Use case: price a travel policy in its currency and in rubles at today's rate.
 */
final readonly class TravelInsuranceCalculator
{
    private const int MONEY_PRECISION = 2;
    private const int RATE_PRECISION = 4;

    public function __construct(
        private SupportedCurrencies $supportedCurrencies,
        private PremiumFormulaInterface $premiumFormula,
        private ExchangeRateProviderInterface $exchangeRateProvider,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws UnsupportedCurrencyException
     * @throws ExchangeRateUnavailableException
     */
    public function calculate(TravelPolicyTerms $terms): TravelInsuranceQuote
    {
        $this->supportedCurrencies->assertSupported($terms->currency);
        $premium = $this->premiumFormula->calculate($terms);
        $rate = $this->exchangeRateProvider->getRate($terms->currency, $this->clock->now());

        $totalCost = round($premium->amount, self::MONEY_PRECISION);
        $exchangeRate = round($rate->rubPerUnit, self::RATE_PRECISION);

        return new TravelInsuranceQuote(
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
