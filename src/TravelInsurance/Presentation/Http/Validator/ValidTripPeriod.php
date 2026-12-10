<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Trip end date must not be before its start date, and the trip must not exceed the duration limit.
 * Checked only when both dates are valid.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class ValidTripPeriod extends Constraint
{
    public string $message = 'End date {{ end }} must not be before start date {{ start }}.';
    public string $tooLongMessage = 'Trip of {{ days }} days exceeds the maximum of {{ max }} days.';

    /**
     * @param string[]|null $groups
     */
    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
    }

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
