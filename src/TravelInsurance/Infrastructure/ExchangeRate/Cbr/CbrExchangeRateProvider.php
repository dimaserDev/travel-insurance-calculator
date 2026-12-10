<?php

declare(strict_types=1);

namespace App\TravelInsurance\Infrastructure\ExchangeRate\Cbr;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRate;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Official Central Bank of Russia rates. The whole daily table is cached until the end
 * of the Moscow day it was requested for, so one HTTP call serves every currency.
 * Failures throw from inside the cache callback and are therefore never cached.
 */
final readonly class CbrExchangeRateProvider implements ExchangeRateProviderInterface
{
    public function __construct(
        private CbrDailyRatesClient $client,
        private CacheInterface $cache,
    ) {
    }

    public function getRate(string $currency, \DateTimeImmutable $date): ExchangeRate
    {
        $moscowDay = $date->setTimezone(new \DateTimeZone(CbrDailyRatesClient::TIMEZONE))->setTime(0, 0);
        // Counted from $date, not from the system time, so the cache follows the injected clock.
        $secondsUntilDayEnds = $moscowDay->modify('+1 day')->getTimestamp() - $date->getTimestamp();

        /** @var CbrDailyRates $dailyRates */
        $dailyRates = $this->cache->get(
            'cbr_daily_rates_'.$moscowDay->format('Y-m-d'),
            function (ItemInterface $item) use ($moscowDay, $secondsUntilDayEnds): CbrDailyRates {
                $item->expiresAfter($secondsUntilDayEnds);

                return $this->client->fetch($moscowDay);
            },
        );

        return $dailyRates->rateFor($currency);
    }
}
