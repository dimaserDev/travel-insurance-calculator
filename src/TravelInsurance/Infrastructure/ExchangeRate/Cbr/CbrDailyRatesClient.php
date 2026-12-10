<?php

declare(strict_types=1);

namespace App\TravelInsurance\Infrastructure\ExchangeRate\Cbr;

use App\TravelInsurance\Application\ExchangeRate\ExchangeRateUnavailableException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Downloads and parses the CBR daily rates table for a date.
 *
 * @see https://www.cbr.ru/development/SXML/
 */
final readonly class CbrDailyRatesClient
{
    /** CBR sets rates for days of this timezone. */
    public const string TIMEZONE = 'Europe/Moscow';

    private const string REQUEST_DATE_FORMAT = 'd/m/Y';
    private const string TABLE_DATE_FORMAT = 'd.m.Y';

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $dailyRatesUrl,
        private float $timeoutSeconds,
    ) {
    }

    /**
     * @param \DateTimeImmutable $date any moment of the wanted day; the day is taken in the CBR (Moscow) timezone
     *
     * @throws ExchangeRateUnavailableException
     */
    public function fetch(\DateTimeImmutable $date): CbrDailyRates
    {
        $cbrDay = $date->setTimezone(new \DateTimeZone(self::TIMEZONE));

        try {
            $xml = $this->httpClient->request('GET', $this->dailyRatesUrl, [
                'query' => ['date_req' => $cbrDay->format(self::REQUEST_DATE_FORMAT)],
                'timeout' => $this->timeoutSeconds,
                'max_duration' => $this->timeoutSeconds,
            ])->getContent();
        } catch (HttpClientExceptionInterface $e) {
            throw new ExchangeRateUnavailableException('CBR rates request failed: '.$e->getMessage(), previous: $e);
        }

        return $this->parse($xml);
    }

    /**
     * @throws ExchangeRateUnavailableException
     */
    private function parse(string $xml): CbrDailyRates
    {
        $previousUseInternalErrors = libxml_use_internal_errors(true);
        try {
            $document = simplexml_load_string($xml, options: \LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseInternalErrors);
        }

        if (false === $document || 'ValCurs' !== $document->getName()) {
            throw new ExchangeRateUnavailableException('CBR returned a response that is not a daily rates table.');
        }

        $rawDate = (string) $document['Date'];
        $date = \DateTimeImmutable::createFromFormat('!'.self::TABLE_DATE_FORMAT, $rawDate, new \DateTimeZone(self::TIMEZONE));
        // Round trip rejects dates PHP would silently roll over, e.g. 31.02.2025 -> 03.03.2025.
        if (false === $date || $date->format(self::TABLE_DATE_FORMAT) !== $rawDate) {
            throw new ExchangeRateUnavailableException('CBR daily rates table has no valid date.');
        }

        $rubPerUnit = [];
        foreach ($document->Valute as $valute) {
            $value = self::parseDecimal((string) $valute->Value);
            $nominal = self::parseDecimal((string) $valute->Nominal);
            // A broken row must not take down the other currencies; its own currency is then reported as absent.
            if (null === $value || $value <= 0 || null === $nominal || $nominal <= 0) {
                continue;
            }
            $rubPerUnit[(string) $valute->CharCode] = $value / $nominal;
        }

        return new CbrDailyRates($date, $rubPerUnit);
    }

    /**
     * CBR uses a comma as the decimal separator: "96,0525".
     */
    private static function parseDecimal(string $value): ?float
    {
        $normalized = str_replace(',', '.', trim($value));

        return is_numeric($normalized) ? (float) $normalized : null;
    }
}
