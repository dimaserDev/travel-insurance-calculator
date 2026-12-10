<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain\Exception;

final class UnsupportedCurrencyException extends \DomainException
{
    public static function forCurrency(string $currency): self
    {
        return new self(\sprintf('Currency "%s" is not supported.', $currency));
    }
}
