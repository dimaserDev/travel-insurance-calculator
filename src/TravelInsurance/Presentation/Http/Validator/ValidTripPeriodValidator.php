<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http\Validator;

use App\TravelInsurance\Domain\TripDurationLimit;
use App\TravelInsurance\Domain\TripPeriod;
use App\TravelInsurance\Presentation\Http\Request\CalculateTravelInsuranceRequest;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class ValidTripPeriodValidator extends ConstraintValidator
{
    public function __construct(
        private readonly TripDurationLimit $durationLimit,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidTripPeriod) {
            throw new UnexpectedTypeException($constraint, ValidTripPeriod::class);
        }

        if (!$value instanceof CalculateTravelInsuranceRequest) {
            throw new UnexpectedValueException($value, CalculateTravelInsuranceRequest::class);
        }

        $start = CalculateTravelInsuranceRequest::parseDate($value->startDate);
        $end = CalculateTravelInsuranceRequest::parseDate($value->endDate);

        // Invalid or missing dates are reported by their own field constraints.
        if (null === $start || null === $end) {
            return;
        }

        if ($end < $start) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ start }}', $this->formatValue($value->startDate))
                ->setParameter('{{ end }}', $this->formatValue($value->endDate))
                ->atPath('endDate')
                ->addViolation();

            return;
        }

        $tripPeriod = new TripPeriod($start, $end);
        if (!$this->durationLimit->allows($tripPeriod)) {
            $this->context->buildViolation($constraint->tooLongMessage)
                ->setParameter('{{ days }}', (string) $tripPeriod->days())
                ->setParameter('{{ max }}', (string) $this->durationLimit->maxDays())
                ->atPath('endDate')
                ->addViolation();
        }
    }
}
