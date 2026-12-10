<?php

declare(strict_types=1);

namespace App\TravelInsurance\Infrastructure\ExchangeRate\Cbr;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRateProviderInterface;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;
use App\TravelInsurance\Domain\ExchangeRate;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Official Central Bank of Russia rates. The whole daily table is cached until the end
 * of the Moscow day it was requested for, so one HTTP call serves every currency.
 * A failed download is never cached (it throws inside the cache callback), and a table
 * that lacks the requested currency is evicted, so the next request asks the CBR again.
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
        // Lifetime is measured from $date (the injected clock); the cache backend then counts it in real time.
        $secondsUntilDayEnds = $moscowDay->modify('+1 day')->getTimestamp() - $date->getTimestamp();
        $cacheKey = 'cbr_daily_rates_'.$moscowDay->format('Y-m-d');

        /** @var CbrDailyRates $dailyRates */
        $dailyRates = $this->cache->get(
            $cacheKey,
            function (ItemInterface $item) use ($moscowDay, $secondsUntilDayEnds): CbrDailyRates {
                $item->expiresAfter($secondsUntilDayEnds);

                return $this->client->fetch($moscowDay);
            },
        );

        try {
            return $dailyRates->rateFor($currency);
        } catch (ExchangeRateUnavailableException $e) {
            $this->cache->delete($cacheKey);

            throw $e;
        }
    }
}
