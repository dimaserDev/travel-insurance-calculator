<?php

declare(strict_types=1);

namespace App\TravelInsurance\Presentation\Http\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class SupportedInsuranceAmount extends Constraint
{
    public string $message = 'Insurance amount {{ value }} is not supported. Supported amounts: {{ supported }}.';

    /**
     * @param string[]|null $groups
     */
    public function __construct(?string $message = null, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
    }
}
