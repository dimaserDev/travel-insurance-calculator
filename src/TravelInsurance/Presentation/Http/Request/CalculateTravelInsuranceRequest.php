<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http\Request;

use App\TravelInsurance\Domain\TravelPolicyTerms;
use App\TravelInsurance\Domain\TripPeriod;
use App\TravelInsurance\Presentation\Http\Validator\SupportedCurrency;
use App\TravelInsurance\Presentation\Http\Validator\SupportedInsuranceAmount;
use App\TravelInsurance\Presentation\Http\Validator\ValidTripPeriod;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Raw JSON body. Fields are nullable so that a missing or null field becomes
 * a validation error (422) instead of a deserialization failure.
 */
#[ValidTripPeriod]
final class CalculateTravelInsuranceRequest
{
    public const string DATE_FORMAT = 'Y-m-d';

    // Plain properties rather than constructor promotion: the serializer then reports a value
    // of the wrong type (30000.5 for an int) as a violation without ever coercing it.

    #[Assert\NotNull]
    #[SupportedInsuranceAmount]
    public ?int $insuranceAmount = null;

    #[Assert\NotNull]
    #[Assert\Date]
    public ?string $startDate = null;

    #[Assert\NotNull]
    #[Assert\Date]
    public ?string $endDate = null;

    #[Assert\NotNull]
    #[SupportedCurrency]
    public ?string $currency = null;

    /**
     * Must be called on a validated request only.
     */
    public function toPolicyTerms(): TravelPolicyTerms
    {
        if (null === $this->insuranceAmount || null === $this->currency) {
            throw new \LogicException('Cannot build policy terms from an unvalidated request.');
        }

        return new TravelPolicyTerms(
            $this->insuranceAmount,
            new TripPeriod(self::requireDate($this->startDate), self::requireDate($this->endDate)),
            $this->currency,
        );
    }

    /**
     * Strict calendar date in DATE_FORMAT, or null when the value is not one.
     */
    public static function parseDate(?string $value): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $value, new \DateTimeZone('UTC'));

        return false !== $date && $date->format(self::DATE_FORMAT) === $value ? $date : null;
    }

    private static function requireDate(?string $value): \DateTimeImmutable
    {
        return self::parseDate($value) ?? throw new \LogicException('Cannot build policy terms from an unvalidated request.');
    }
}
