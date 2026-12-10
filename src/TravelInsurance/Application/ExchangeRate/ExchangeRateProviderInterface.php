<?php

declare(strict_types=1);

namespace App\TravelInsurance\Application\ExchangeRate;

use App\TravelInsurance\Domain\ExchangeRate;

interface ExchangeRateProviderInterface
{
    /**
     * Returns the rate in force on $date. The returned rate date may be earlier than
     * $date when no rate is set for that day (weekends, holidays).
     *
     * @throws ExchangeRateUnavailableException
     */
    public function getRate(string $currency, \DateTimeImmutable $date): ExchangeRate;
}
