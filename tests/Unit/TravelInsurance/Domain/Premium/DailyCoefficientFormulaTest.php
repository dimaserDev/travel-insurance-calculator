<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Domain\Premium;

use App\TravelInsurance\Domain\DailyCoefficientTable;
use App\TravelInsurance\Domain\Exception\UnsupportedInsuranceAmountException;
use App\TravelInsurance\Domain\Premium\DailyCoefficientFormula;
use App\TravelInsurance\Domain\TravelPolicyTerms;
use App\TravelInsurance\Domain\TripPeriod;
use PHPUnit\Framework\TestCase;

final class DailyCoefficientFormulaTest extends TestCase
{
    private DailyCoefficientFormula $formula;

    protected function setUp(): void
    {
        $this->formula = new DailyCoefficientFormula(new DailyCoefficientTable([30000 => 0.6, 50000 => 0.8]));
    }

    public function testMultipliesDailyCoefficientByTripDays(): void
    {
        $premium = $this->formula->calculate(self::terms(30000, '2025-10-01', '2025-10-03'));

        self::assertEqualsWithDelta(1.8, $premium->amount, 1e-9);
        self::assertSame(0.6, $premium->dailyCoefficient);
        self::assertSame(3, $premium->tripDays);
    }

    public function testUsesCoefficientOfTheInsuranceAmount(): void
    {
        $premium = $this->formula->calculate(self::terms(50000, '2025-10-01', '2025-10-02'));

        self::assertEqualsWithDelta(1.6, $premium->amount, 1e-9);
        self::assertSame(0.8, $premium->dailyCoefficient);
    }

    public function testRejectsAmountMissingFromTable(): void
    {
        $this->expectException(UnsupportedInsuranceAmountException::class);

        $this->formula->calculate(self::terms(40000, '2025-10-01', '2025-10-01'));
    }

    private static function terms(int $insuranceAmount, string $start, string $end): TravelPolicyTerms
    {
        return new TravelPolicyTerms(
            $insuranceAmount,
            new TripPeriod(new \DateTimeImmutable($start), new \DateTimeImmutable($end)),
            'EUR',
        );
    }
}
