<?php

declare(strict_types=1);

namespace App\TravelInsurance\Application\ExchangeRate;

/**
 * Price of one unit of a foreign currency in rubles, as set on a given date.
 */
final readonly class ExchangeRate
{
    public function __construct(
        public string $currency,
        public float $rubPerUnit,
        public \DateTimeImmutable $date,
    ) {
    }
}
