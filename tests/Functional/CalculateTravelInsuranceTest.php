<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FakeCbrResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Full HTTP round trip with the production wiring; only the CBR server is faked.
 * "Today" is fixed by the test clock to Sunday 2025-10-05 in Moscow.
 */
final class CalculateTravelInsuranceTest extends WebTestCase
{
    private const string URL = '/api/travel-insurance/calculate';

    private const array EXAMPLE = [
        'insuranceAmount' => 30000,
        'startDate' => '2025-10-01',
        'endDate' => '2025-10-03',
        'currency' => 'EUR',
    ];

    private KernelBrowser $client;
    private FakeCbrResponseFactory $cbr;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $cbr = self::getContainer()->get(FakeCbrResponseFactory::class);
        self::assertInstanceOf(FakeCbrResponseFactory::class, $cbr);
        $this->cbr = $cbr;
    }

    public function testCalculatesAssignmentExample(): void
    {
        $this->cbr->respondWith(FakeCbrResponseFactory::fixture('XML_daily_test_rates.xml'));

        $this->postJson(self::EXAMPLE);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            'insuranceAmount' => 30000,
            'currency' => 'EUR',
            'tripDays' => 3,
            'dailyCoefficient' => 0.6,
            'totalCost' => 1.8,
            'totalCostRub' => 144.0,
            'exchangeRate' => 80.0,
            'exchangeRateDate' => '2025-10-04',
        ], $this->responseData());
    }

    public function testOneDayTripCostsOneDay(): void
    {
        $this->cbr->respondWith(FakeCbrResponseFactory::fixture('XML_daily_test_rates.xml'));

        $this->postJson(['endDate' => '2025-10-01'] + self::EXAMPLE);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(1, $this->responseData()['tripDays']);
        self::assertSame(0.6, $this->responseData()['totalCost']);
    }

    public function testAcceptsTripOfMaximumLength(): void
    {
        $this->cbr->respondWith(FakeCbrResponseFactory::fixture('XML_daily_test_rates.xml'));

        $this->postJson(['startDate' => '2025-01-01', 'endDate' => '2025-12-31'] + self::EXAMPLE);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(365, $this->responseData()['tripDays']);
    }

    public function testCalculatesHigherAmountInUsd(): void
    {
        $this->cbr->respondWith(FakeCbrResponseFactory::fixture('XML_daily_test_rates.xml'));

        $this->postJson(['insuranceAmount' => 50000, 'startDate' => '2025-10-01', 'endDate' => '2025-10-02', 'currency' => 'USD']);

        self::assertResponseStatusCodeSame(200);
        $data = $this->responseData();
        self::assertSame(0.8, $data['dailyCoefficient']);
        self::assertSame(1.6, $data['totalCost']);
        self::assertSame(90.1234, $data['exchangeRate']);
        self::assertSame(144.2, $data['totalCostRub']);
    }

    public function testOnWeekendUsesLatestPublishedRateAndReportsItsDate(): void
    {
        $this->cbr->respondWith(FakeCbrResponseFactory::fixture('XML_daily_2025-10-04.xml'));

        $this->postJson(self::EXAMPLE);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('https://www.cbr.ru/scripts/XML_daily.asp?date_req=05/10/2025', urldecode((string) $this->cbr->lastRequestedUrl()));
        self::assertSame('2025-10-04', $this->responseData()['exchangeRateDate']);
        self::assertSame(96.0525, $this->responseData()['exchangeRate']);
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidFields')]
    public function testRejectsInvalidField(array $override, string $field): void
    {
        $this->postJson($override + self::EXAMPLE);

        self::assertResponseStatusCodeSame(422);
        $data = $this->responseData();
        self::assertSame('Request validation failed.', $data['error']);
        self::assertSame([$field], array_column($data['violations'], 'field'));
        self::assertNotEmpty($data['violations'][0]['message']);
        self::assertSame(0, $this->cbr->requestCount());
    }

    public function testErrorMessageIsReadableWithoutJsonDecoding(): void
    {
        $this->postJson(['currency' => 'GBP'] + self::EXAMPLE);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(
            'Currency \"GBP\" is not supported',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidFields(): iterable
    {
        yield 'unsupported amount' => [['insuranceAmount' => 40000], 'insuranceAmount'];
        yield 'fractional amount' => [['insuranceAmount' => 30000.5], 'insuranceAmount'];
        yield 'amount as text' => [['insuranceAmount' => 'abc'], 'insuranceAmount'];
        yield 'amount as numeric string' => [['insuranceAmount' => '30000'], 'insuranceAmount'];
        yield 'null amount' => [['insuranceAmount' => null], 'insuranceAmount'];
        yield 'unsupported currency' => [['currency' => 'GBP'], 'currency'];
        yield 'lowercase currency' => [['currency' => 'eur'], 'currency'];
        yield 'padded currency' => [['currency' => ' EUR'], 'currency'];
        yield 'two-letter currency' => [['currency' => 'EU'], 'currency'];
        yield 'currency as number' => [['currency' => 978], 'currency'];
        yield 'month 13' => [['startDate' => '2025-13-01'], 'startDate'];
        yield 'dotted date' => [['startDate' => '01.10.2025'], 'startDate'];
        yield 'February 30' => [['endDate' => '2025-02-30'], 'endDate'];
        yield 'date with time' => [['endDate' => '2025-10-03T10:00:00'], 'endDate'];
        yield 'end before start' => [['startDate' => '2025-10-03', 'endDate' => '2025-10-01'], 'endDate'];
        yield 'unknown field' => [['promoCode' => 'X'], 'promoCode'];
        yield 'trip longer than limit' => [['startDate' => '0001-01-01', 'endDate' => '9999-12-31'], 'endDate'];
    }

    public function testReportsEveryMissingField(): void
    {
        $this->client->request('POST', self::URL, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            ['insuranceAmount', 'startDate', 'endDate', 'currency'],
            array_column($this->responseData()['violations'], 'field'),
        );
    }

    #[DataProvider('malformedBodies')]
    public function testRejectsMalformedBody(string $body): void
    {
        $this->client->request('POST', self::URL, server: ['CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->responseData()['violations']);
        self::assertNotEmpty($this->responseData()['error']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedBodies(): iterable
    {
        yield 'broken JSON' => ['{oops'];
        yield 'empty body' => [''];
        yield 'JSON array' => ['[]'];
        yield 'JSON string' => ['"EUR"'];
    }

    public function testRejectsNonJsonContentType(): void
    {
        $this->client->request('POST', self::URL, server: ['CONTENT_TYPE' => 'text/plain'], content: (string) json_encode(self::EXAMPLE));

        self::assertResponseStatusCodeSame(415);
        self::assertSame([], $this->responseData()['violations']);
    }

    public function testInvalidUtf8InHostHeaderIsAClientError(): void
    {
        // Built by hand, as a web server would pass it: the test browser itself refuses such a Host.
        $request = new Request(
            server: [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => self::URL,
                'CONTENT_TYPE' => 'application/json',
                'HTTP_HOST' => "\xFF",
            ],
            content: (string) json_encode(self::EXAMPLE),
        );

        $response = $this->client->getKernel()->handle($request);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertJson((string) $response->getContent());
    }

    #[DataProvider('cbrFailures')]
    public function testAnswers503WhenRateIsUnavailable(MockResponse $cbrResponse): void
    {
        $this->cbr->respondWith($cbrResponse);

        $this->postJson(self::EXAMPLE);

        self::assertResponseStatusCodeSame(503);
        self::assertSame([
            'error' => 'Exchange rate is temporarily unavailable, please try again later.',
            'violations' => [],
        ], $this->responseData());
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function cbrFailures(): iterable
    {
        // Every parsing failure mode is covered by CbrDailyRatesClientTest; here only the HTTP mapping to 503 matters.
        yield 'transport error' => [new MockResponse('', ['error' => 'Connection timed out'])];
        yield 'currency absent' => [new MockResponse(
            '<?xml version="1.0" encoding="windows-1251"?><ValCurs Date="04.10.2025" name="Foreign Currency Market">'
            .'<Valute ID="R01235"><NumCode>840</NumCode><CharCode>USD</CharCode><Nominal>1</Nominal><Value>81,8969</Value></Valute>'
            .'</ValCurs>',
        )];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function postJson(array $payload): void
    {
        $this->client->request(
            'POST',
            self::URL,
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function responseData(): array
    {
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
