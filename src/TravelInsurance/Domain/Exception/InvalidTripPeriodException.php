<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain\Exception;

final class InvalidTripPeriodException extends \DomainException
{
    public static function endsBeforeStart(\DateTimeImmutable $start, \DateTimeImmutable $end): self
    {
        return new self(\sprintf(
            'Trip end date %s is before start date %s.',
            $end->format('Y-m-d'),
            $start->format('Y-m-d'),
        ));
    }
}
