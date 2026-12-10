<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Infrastructure\ExchangeRate\Cbr;

use App\Tests\Support\FakeCbrResponseFactory;
use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;
use App\TravelInsurance\Infrastructure\ExchangeRate\Cbr\CbrDailyRatesClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CbrDailyRatesClientTest extends TestCase
{
    private const string URL = 'https://www.cbr.ru/scripts/XML_daily.asp';

    public function testRequestsTableForTheGivenDay(): void
    {
        $response = FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml');

        self::client($response)->fetch(new \DateTimeImmutable('2025-10-05', new \DateTimeZone('Europe/Moscow')));

        self::assertSame('GET', $response->getRequestMethod());
        self::assertSame(self::URL.'?date_req=05/10/2025', urldecode($response->getRequestUrl()));
        self::assertSame(5.0, $response->getRequestOptions()['timeout']);
        self::assertSame(5.0, $response->getRequestOptions()['max_duration']);
    }

    public function testRequestsTheMoscowDayOfTheGivenMoment(): void
    {
        $response = FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml');

        // 21:30 UTC on Oct 4 is already 00:30 on Oct 5 in Moscow.
        self::client($response)->fetch(new \DateTimeImmutable('2025-10-04 21:30', new \DateTimeZone('UTC')));

        self::assertStringEndsWith('date_req=05/10/2025', urldecode($response->getRequestUrl()));
    }

    public function testNonPositiveRateIsTreatedAsAbsent(): void
    {
        $rates = self::client(new MockResponse(self::table(
            '<Valute><CharCode>USD</CharCode><Nominal>1</Nominal><Value>0,0000</Value></Valute>'
            .'<Valute><CharCode>GBP</CharCode><Nominal>1</Nominal><Value>-109,9138</Value></Valute>'
            .'<Valute><CharCode>EUR</CharCode><Nominal>1</Nominal><Value>80,0000</Value></Valute>',
        )))->fetch(new \DateTimeImmutable('2025-10-05'));

        self::assertSame(80.0, $rates->rateFor('EUR')->rubPerUnit);
        foreach (['USD', 'GBP'] as $currency) {
            try {
                $rates->rateFor($currency);
                self::fail(\sprintf('A non-positive %s rate must not be usable.', $currency));
            } catch (ExchangeRateUnavailableException) {
            }
        }
    }

    public function testParsesRealCbrResponse(): void
    {
        $rates = self::client(FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'))
            ->fetch(new \DateTimeImmutable('2025-10-05'));

        $eur = $rates->rateFor('EUR');
        self::assertSame('EUR', $eur->currency);
        self::assertSame(96.0525, $eur->rubPerUnit);
        self::assertSame(81.8969, $rates->rateFor('USD')->rubPerUnit);
    }

    public function testReportsTheDateOfTheTableNotTheRequestedDay(): void
    {
        // Requested for Sunday, CBR answers with the table set on Saturday.
        $rates = self::client(FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'))
            ->fetch(new \DateTimeImmutable('2025-10-05'));

        self::assertSame('2025-10-04', $rates->rateFor('EUR')->date->format('Y-m-d'));
    }

    public function testDividesValueByNominal(): void
    {
        // <Nominal>100</Nominal><Value>55,5912</Value>: 100 yen cost 55.5912 rubles.
        $rates = self::client(FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'))
            ->fetch(new \DateTimeImmutable('2025-10-05'));

        self::assertEqualsWithDelta(0.555912, $rates->rateFor('JPY')->rubPerUnit, 1e-9);
    }

    public function testCurrencyMissingFromTableIsUnavailable(): void
    {
        $rates = self::client(new MockResponse(self::table('<Valute ID="R01239"><CharCode>EUR</CharCode><Nominal>1</Nominal><Value>80,0000</Value></Valute>')))
            ->fetch(new \DateTimeImmutable('2025-10-05'));

        $this->expectException(ExchangeRateUnavailableException::class);

        $rates->rateFor('USD');
    }

    public function testMalformedRowOfAnotherCurrencyDoesNotHideTheRest(): void
    {
        $rates = self::client(new MockResponse(self::table(
            '<Valute><CharCode>USD</CharCode><Nominal>1</Nominal><Value>n/a</Value></Valute>'
            .'<Valute><CharCode>JPY</CharCode><Nominal>0</Nominal><Value>55,5912</Value></Valute>'
            .'<Valute><CharCode>EUR</CharCode><Nominal>1</Nominal><Value>80,0000</Value></Valute>',
        )))->fetch(new \DateTimeImmutable('2025-10-05'));

        self::assertSame(80.0, $rates->rateFor('EUR')->rubPerUnit);

        $this->expectException(ExchangeRateUnavailableException::class);
        $rates->rateFor('USD');
    }

    #[DataProvider('brokenResponses')]
    public function testBrokenResponseIsUnavailable(MockResponse $response): void
    {
        $this->expectException(ExchangeRateUnavailableException::class);

        self::client($response)->fetch(new \DateTimeImmutable('2025-10-05'));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function brokenResponses(): iterable
    {
        yield 'transport error' => [new MockResponse('', ['error' => 'Could not resolve host: www.cbr.ru'])];
        yield 'server error' => [new MockResponse('Service Unavailable', ['http_code' => 503])];
        yield 'not XML' => [new MockResponse('<html><body>Maintenance</body>')];
        yield 'other XML document' => [new MockResponse('<?xml version="1.0"?><error>Bad date</error>')];
        yield 'table without date' => [new MockResponse('<?xml version="1.0"?><ValCurs name="Foreign Currency Market"></ValCurs>')];
        yield 'non-existent table date' => [new MockResponse('<?xml version="1.0"?><ValCurs Date="31.02.2025" name="Foreign Currency Market"></ValCurs>')];
    }

    private static function client(MockResponse $response): CbrDailyRatesClient
    {
        return new CbrDailyRatesClient(new MockHttpClient($response), self::URL, 5.0);
    }

    private static function table(string $valutes): string
    {
        return '<?xml version="1.0" encoding="windows-1251"?><ValCurs Date="04.10.2025" name="Foreign Currency Market">'.$valutes.'</ValCurs>';
    }
}
