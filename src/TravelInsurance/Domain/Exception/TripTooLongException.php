<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain\Exception;

final class TripTooLongException extends \DomainException
{
    public static function forDays(int $tripDays, int $maxDays): self
    {
        return new self(\sprintf('Trip of %d days exceeds the maximum of %d days.', $tripDays, $maxDays));
    }
}
