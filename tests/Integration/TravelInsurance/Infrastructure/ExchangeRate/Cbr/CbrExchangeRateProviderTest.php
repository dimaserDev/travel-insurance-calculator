<?php

declare(strict_types=1);

namespace App\Tests\Integration\TravelInsurance\Infrastructure\ExchangeRate\Cbr;

use App\Tests\Support\FakeCbrResponseFactory;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateProviderInterface;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The rate provider as wired in the container: real CBR client, real HTTP client
 * (answered by a fake CBR) and the real cache pool.
 */
final class CbrExchangeRateProviderTest extends KernelTestCase
{
    private ExchangeRateProviderInterface $provider;
    private FakeCbrResponseFactory $cbr;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $provider = $container->get(ExchangeRateProviderInterface::class);
        self::assertInstanceOf(ExchangeRateProviderInterface::class, $provider);
        $this->provider = $provider;

        $cbr = $container->get(FakeCbrResponseFactory::class);
        self::assertInstanceOf(FakeCbrResponseFactory::class, $cbr);
        $this->cbr = $cbr;
    }

    public function testOneCbrCallServesAllCurrenciesOfTheDay(): void
    {
        $this->cbr->respondWith(FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'));
        $morning = new \DateTimeImmutable('2025-10-05 09:00', new \DateTimeZone('Europe/Moscow'));
        $evening = new \DateTimeImmutable('2025-10-05 21:00', new \DateTimeZone('Europe/Moscow'));

        $eur = $this->provider->getRate('EUR', $morning);
        $usd = $this->provider->getRate('USD', $evening);

        self::assertSame(1, $this->cbr->requestCount());
        self::assertSame(96.0525, $eur->rubPerUnit);
        self::assertSame(81.8969, $usd->rubPerUnit);
    }

    public function testCachesPerMoscowDay(): void
    {
        $this->cbr->respondWith(
            FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'),
            FakeCbrResponseFactory::fixture('XML_daily_test_rates.xml'),
        );

        $lateEvening = $this->provider->getRate('EUR', new \DateTimeImmutable('2025-10-05 23:30', new \DateTimeZone('Europe/Moscow')));
        // 21:30 UTC on Oct 5 is already 00:30 on Oct 6 in Moscow: a new day, a new table.
        $nextDay = $this->provider->getRate('EUR', new \DateTimeImmutable('2025-10-05 21:30', new \DateTimeZone('UTC')));

        self::assertSame(2, $this->cbr->requestCount());
        self::assertStringEndsWith('date_req=06/10/2025', urldecode((string) $this->cbr->lastRequestedUrl()));
        self::assertSame(96.0525, $lateEvening->rubPerUnit);
        self::assertSame(80.0, $nextDay->rubPerUnit, 'The new day must be served from the new table, not from the cache.');
    }

    public function testTableWithoutTheCurrencyIsNotKeptForTheDay(): void
    {
        $this->cbr->respondWith(
            new MockResponse('<?xml version="1.0"?><ValCurs Date="04.10.2025" name="Foreign Currency Market"></ValCurs>'),
            FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'),
        );
        $today = new \DateTimeImmutable('2025-10-05 12:00', new \DateTimeZone('Europe/Moscow'));

        try {
            $this->provider->getRate('EUR', $today);
            self::fail('A table without the currency must surface as unavailable rate.');
        } catch (ExchangeRateUnavailableException) {
        }

        self::assertSame(96.0525, $this->provider->getRate('EUR', $today)->rubPerUnit);
        self::assertSame(2, $this->cbr->requestCount());
    }

    public function testFailureIsNotCached(): void
    {
        $this->cbr->respondWith(
            new MockResponse('', ['http_code' => 500]),
            FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'),
        );
        $today = new \DateTimeImmutable('2025-10-05 12:00', new \DateTimeZone('Europe/Moscow'));

        try {
            $this->provider->getRate('EUR', $today);
            self::fail('CBR outage must surface as unavailable rate.');
        } catch (ExchangeRateUnavailableException) {
        }

        self::assertSame(96.0525, $this->provider->getRate('EUR', $today)->rubPerUnit);
        self::assertSame(2, $this->cbr->requestCount());
    }
}
