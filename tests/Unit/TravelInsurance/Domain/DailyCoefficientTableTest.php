<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Domain;

use App\TravelInsurance\Domain\DailyCoefficientTable;
use App\TravelInsurance\Domain\Exception\UnsupportedInsuranceAmountException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DailyCoefficientTableTest extends TestCase
{
    public function testReturnsCoefficientOfListedAmount(): void
    {
        $table = new DailyCoefficientTable([30000 => 0.6, 50000 => 0.8]);

        self::assertSame(0.6, $table->coefficientFor(30000));
        self::assertSame(0.8, $table->coefficientFor(50000));
    }

    public function testSupportsOnlyListedAmounts(): void
    {
        $table = new DailyCoefficientTable([30000 => 0.6, 50000 => 0.8]);

        self::assertTrue($table->supports(50000));
        self::assertFalse($table->supports(40000));
    }

    public function testRejectsUnlistedAmount(): void
    {
        $table = new DailyCoefficientTable([30000 => 0.6]);

        $this->expectException(UnsupportedInsuranceAmountException::class);

        $table->coefficientFor(40000);
    }

    public function testAcceptsIntegerCoefficientFromConfig(): void
    {
        $table = new DailyCoefficientTable([100000 => 1]);

        self::assertSame(1.0, $table->coefficientFor(100000));
    }

    /**
     * @param array<int, float> $coefficients
     */
    #[DataProvider('invalidTables')]
    public function testRejectsInvalidConfiguration(array $coefficients): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DailyCoefficientTable($coefficients);
    }

    /**
     * @return iterable<string, array{array<int, float>}>
     */
    public static function invalidTables(): iterable
    {
        yield 'empty' => [[]];
        yield 'zero coefficient' => [[30000 => 0.0]];
        yield 'negative amount' => [[-1 => 0.6]];
    }
}
