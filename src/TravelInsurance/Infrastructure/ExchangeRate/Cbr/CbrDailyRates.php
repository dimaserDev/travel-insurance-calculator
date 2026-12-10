<?php

declare(strict_types=1);

namespace App\TravelInsurance\Infrastructure\ExchangeRate\Cbr;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRate;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;

/**
 * One parsed CBR daily rates table (XML_daily.asp response).
 */
final readonly class CbrDailyRates
{
    /**
     * @param \DateTimeImmutable   $date       date the rates are set for (ValCurs/@Date)
     * @param array<string, float> $rubPerUnit currency code => rubles per one unit
     */
    public function __construct(
        public \DateTimeImmutable $date,
        private array $rubPerUnit,
    ) {
    }

    /**
     * @throws ExchangeRateUnavailableException
     */
    public function rateFor(string $currency): ExchangeRate
    {
        if (!\array_key_exists($currency, $this->rubPerUnit)) {
            throw new ExchangeRateUnavailableException(\sprintf('CBR has no %s rate for %s.', $currency, $this->date->format('Y-m-d')));
        }

        return new ExchangeRate($currency, $this->rubPerUnit[$currency], $this->date);
    }
}
