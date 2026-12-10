<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http\Validator;

use App\TravelInsurance\Domain\DailyCoefficientTable;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class SupportedInsuranceAmountValidator extends ConstraintValidator
{
    public function __construct(
        private readonly DailyCoefficientTable $coefficients,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof SupportedInsuranceAmount) {
            throw new UnexpectedTypeException($constraint, SupportedInsuranceAmount::class);
        }

        if (null === $value) {
            return;
        }

        if (!\is_int($value)) {
            throw new UnexpectedValueException($value, 'int');
        }

        if ($this->coefficients->supports($value)) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ value }}', (string) $value)
            ->setParameter('{{ supported }}', implode(', ', $this->coefficients->insuranceAmounts()))
            ->addViolation();
    }
}
