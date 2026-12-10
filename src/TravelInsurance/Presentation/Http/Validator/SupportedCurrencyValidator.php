<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http\Validator;

use App\TravelInsurance\Domain\SupportedCurrencies;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Exact match only: "eur" or " EUR" are rejected, not normalized.
 */
final class SupportedCurrencyValidator extends ConstraintValidator
{
    public function __construct(
        private readonly SupportedCurrencies $currencies,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof SupportedCurrency) {
            throw new UnexpectedTypeException($constraint, SupportedCurrency::class);
        }

        if (null === $value) {
            return;
        }

        if (!\is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        if ($this->currencies->supports($value)) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ value }}', $this->formatValue($value))
            ->setParameter('{{ supported }}', implode(', ', $this->currencies->codes()))
            ->addViolation();
    }
}
