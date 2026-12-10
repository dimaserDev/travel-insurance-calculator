<?php

declare(strict_types=1);

namespace App\Tests\Unit\TravelInsurance\Domain;

use App\TravelInsurance\Domain\SupportedCurrencies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SupportedCurrenciesTest extends TestCase
{
    public function testSupportsListedCurrency(): void
    {
        self::assertTrue((new SupportedCurrencies(['EUR', 'USD']))->supports('USD'));
    }

    #[DataProvider('unsupportedCodes')]
    public function testMatchesExactCodeOnly(string $code): void
    {
        self::assertFalse((new SupportedCurrencies(['EUR', 'USD']))->supports($code));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsupportedCodes(): iterable
    {
        yield 'not listed' => ['GBP'];
        yield 'lowercase' => ['eur'];
        yield 'padded' => [' EUR'];
        yield 'truncated' => ['EU'];
    }

    /**
     * @param list<string> $codes
     */
    #[DataProvider('invalidLists')]
    public function testRejectsInvalidConfiguration(array $codes): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SupportedCurrencies($codes);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function invalidLists(): iterable
    {
        yield 'empty' => [[]];
        yield 'lowercase code' => [['eur']];
        yield 'numeric code' => [['978']];
    }
}
