<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRate;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateProviderInterface;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;

/**
 * Fake rate source with fixed rates; records the dates it was asked for.
 */
final class InMemoryExchangeRateProvider implements ExchangeRateProviderInterface
{
    /** @var list<\DateTimeImmutable> */
    public private(set) array $requestedDates = [];

    /**
     * @param array<string, float> $rubPerUnit currency => rate
     */
    public function __construct(
        private readonly array $rubPerUnit,
        private readonly \DateTimeImmutable $rateDate,
    ) {
    }

    public function getRate(string $currency, \DateTimeImmutable $date): ExchangeRate
    {
        $this->requestedDates[] = $date;

        if (!\array_key_exists($currency, $this->rubPerUnit)) {
            throw new ExchangeRateUnavailableException(\sprintf('No %s rate.', $currency));
        }

        return new ExchangeRate($currency, $this->rubPerUnit[$currency], $this->rateDate);
    }
}
