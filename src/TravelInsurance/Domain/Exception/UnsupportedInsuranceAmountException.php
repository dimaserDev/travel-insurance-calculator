<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain\Exception;

final class UnsupportedInsuranceAmountException extends \DomainException
{
    public static function forAmount(int $insuranceAmount): self
    {
        return new self(\sprintf('Insurance amount %d is not supported.', $insuranceAmount));
    }
}
