<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Domain;

use App\TravelInsurance\Domain\ExchangeRate;
use App\TravelInsurance\Domain\Premium\Premium;
use App\TravelInsurance\Domain\TravelInsuranceQuote;
use App\TravelInsurance\Domain\TravelPolicyTerms;
use App\TravelInsurance\Domain\TripPeriod;
use PHPUnit\Framework\TestCase;

final class TravelInsuranceQuoteTest extends TestCase
{
    public function testPricesAssignmentExample(): void
    {
        $quote = TravelInsuranceQuote::price(
            self::terms(30000, 'EUR'),
            new Premium(0.6 * 3, 0.6, 3),
            self::rate('EUR', 80.0),
        );

        self::assertSame(1.8, $quote->totalCost);
        self::assertSame(80.0, $quote->exchangeRate);
        self::assertSame(144.0, $quote->totalCostRub);
    }

    public function testRoundsRateToFourDecimals(): void
    {
        $quote = TravelInsuranceQuote::price(
            self::terms(50000, 'USD'),
            new Premium(0.8 * 2, 0.8, 2),
            self::rate('USD', 90.12345),
        );

        self::assertSame(1.6, $quote->totalCost);
        self::assertSame(90.1235, $quote->exchangeRate);
        self::assertSame(144.2, $quote->totalCostRub);
    }

    public function testConvertsTheRoundedCostThatTheCustomerSees(): void
    {
        // Converting the unrounded 0.335 would give 33.5 RUB; the customer sees 0.34, so the RUB price is 34.
        $quote = TravelInsuranceQuote::price(
            self::terms(30000, 'EUR'),
            new Premium(0.335, 0.335, 1),
            self::rate('EUR', 100.0),
        );

        self::assertSame(0.34, $quote->totalCost);
        self::assertSame(34.0, $quote->totalCostRub);
    }

    public function testRejectsRateOfAnotherCurrency(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TravelInsuranceQuote::price(self::terms(30000, 'EUR'), new Premium(1.8, 0.6, 3), self::rate('USD', 90.0));
    }

    private static function terms(int $insuranceAmount, string $currency): TravelPolicyTerms
    {
        return new TravelPolicyTerms(
            $insuranceAmount,
            new TripPeriod(new \DateTimeImmutable('2025-10-01'), new \DateTimeImmutable('2025-10-03')),
            $currency,
        );
    }

    private static function rate(string $currency, float $rubPerUnit): ExchangeRate
    {
        return new ExchangeRate($currency, $rubPerUnit, new \DateTimeImmutable('2025-10-04'));
    }
}
