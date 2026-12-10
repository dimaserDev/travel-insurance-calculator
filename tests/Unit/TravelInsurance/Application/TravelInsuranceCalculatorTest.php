<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Application;

use App\Tests\Support\InMemoryExchangeRateProvider;
use App\TravelInsurance\Application\TravelInsuranceCalculator;
use App\TravelInsurance\Domain\DailyCoefficientTable;
use App\TravelInsurance\Domain\Exception\TripTooLongException;
use App\TravelInsurance\Domain\Exception\UnsupportedCurrencyException;
use App\TravelInsurance\Domain\Premium\DailyCoefficientFormula;
use App\TravelInsurance\Domain\SupportedCurrencies;
use App\TravelInsurance\Domain\TravelPolicyTerms;
use App\TravelInsurance\Domain\TripDurationLimit;
use App\TravelInsurance\Domain\TripPeriod;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class TravelInsuranceCalculatorTest extends TestCase
{
    private const string NOW = '2025-10-05 12:00:00';

    public function testPricesTermsAtTodaysRate(): void
    {
        $calculator = self::calculator([30000 => 0.6], ['EUR' => 80.0]);

        $quote = $calculator->calculate(self::terms(30000, '2025-10-01', '2025-10-03', 'EUR'));

        self::assertSame(30000, $quote->insuranceAmount);
        self::assertSame('EUR', $quote->currency);
        self::assertSame(3, $quote->tripDays);
        self::assertSame(0.6, $quote->dailyCoefficient);
        self::assertSame(1.8, $quote->totalCost);
        self::assertSame(80.0, $quote->exchangeRate);
        self::assertSame(144.0, $quote->totalCostRub);
    }

    public function testUsesTodaysRateAndReportsItsActualDate(): void
    {
        $saturday = new \DateTimeImmutable('2025-10-04');
        $rates = new InMemoryExchangeRateProvider(['EUR' => 80.0], $saturday);
        $calculator = new TravelInsuranceCalculator(
            new SupportedCurrencies(['EUR', 'USD']),
            new TripDurationLimit(365),
            new DailyCoefficientFormula(new DailyCoefficientTable([30000 => 0.6])),
            $rates,
            new MockClock(self::NOW, 'Europe/Moscow'),
        );

        $quote = $calculator->calculate(self::terms(30000, '2025-10-01', '2025-10-03', 'EUR'));

        self::assertCount(1, $rates->requestedDates);
        self::assertSame(self::NOW, $rates->requestedDates[0]->format('Y-m-d H:i:s'));
        self::assertSame($saturday, $quote->exchangeRateDate);
    }

    public function testRejectsUnsupportedCurrencyWithoutAskingForARate(): void
    {
        $rates = new InMemoryExchangeRateProvider(['GBP' => 100.0], new \DateTimeImmutable('2025-10-04'));
        $calculator = new TravelInsuranceCalculator(
            new SupportedCurrencies(['EUR', 'USD']),
            new TripDurationLimit(365),
            new DailyCoefficientFormula(new DailyCoefficientTable([30000 => 0.6])),
            $rates,
            new MockClock(self::NOW, 'Europe/Moscow'),
        );

        try {
            $calculator->calculate(self::terms(30000, '2025-10-01', '2025-10-03', 'GBP'));
            self::fail('Unsupported currency must be rejected.');
        } catch (UnsupportedCurrencyException) {
        }

        self::assertSame([], $rates->requestedDates);
    }

    public function testRejectsTooLongTripWithoutAskingForARate(): void
    {
        $rates = new InMemoryExchangeRateProvider(['EUR' => 80.0], new \DateTimeImmutable('2025-10-04'));
        $calculator = new TravelInsuranceCalculator(
            new SupportedCurrencies(['EUR', 'USD']),
            new TripDurationLimit(2),
            new DailyCoefficientFormula(new DailyCoefficientTable([30000 => 0.6])),
            $rates,
            new MockClock(self::NOW, 'Europe/Moscow'),
        );

        try {
            $calculator->calculate(self::terms(30000, '2025-10-01', '2025-10-03', 'EUR'));
            self::fail('Too long trip must be rejected.');
        } catch (TripTooLongException) {
        }

        self::assertSame([], $rates->requestedDates);
    }

    /**
     * @param array<int, float>    $coefficients
     * @param array<string, float> $rates
     */
    private static function calculator(array $coefficients, array $rates): TravelInsuranceCalculator
    {
        return new TravelInsuranceCalculator(
            new SupportedCurrencies(['EUR', 'USD']),
            new TripDurationLimit(365),
            new DailyCoefficientFormula(new DailyCoefficientTable($coefficients)),
            new InMemoryExchangeRateProvider($rates, new \DateTimeImmutable('2025-10-04')),
            new MockClock(self::NOW, 'Europe/Moscow'),
        );
    }

    private static function terms(int $insuranceAmount, string $start, string $end, string $currency): TravelPolicyTerms
    {
        return new TravelPolicyTerms(
            $insuranceAmount,
            new TripPeriod(new \DateTimeImmutable($start), new \DateTimeImmutable($end)),
            $currency,
        );
    }
}
