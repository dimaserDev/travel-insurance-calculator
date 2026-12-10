<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain;

use App\TravelInsurance\Domain\Exception\UnsupportedInsuranceAmountException;

/**
 * Daily coefficient per insurance amount. The only source of truth for which amounts can be insured.
 */
final readonly class DailyCoefficientTable
{
    /** @var array<int, float> */
    private array $coefficients;

    /**
     * @param array<int, float|int> $coefficients insurance amount => daily coefficient
     */
    public function __construct(array $coefficients)
    {
        if ([] === $coefficients) {
            throw new \InvalidArgumentException('Daily coefficient table must not be empty.');
        }

        $normalized = [];
        foreach ($coefficients as $insuranceAmount => $coefficient) {
            if ($insuranceAmount <= 0 || $coefficient <= 0) {
                throw new \InvalidArgumentException(\sprintf('Invalid daily coefficient entry: %d => %s.', $insuranceAmount, $coefficient));
            }
            $normalized[$insuranceAmount] = (float) $coefficient;
        }

        $this->coefficients = $normalized;
    }

    public function supports(int $insuranceAmount): bool
    {
        return \array_key_exists($insuranceAmount, $this->coefficients);
    }

    /**
     * @throws UnsupportedInsuranceAmountException
     */
    public function coefficientFor(int $insuranceAmount): float
    {
        return $this->coefficients[$insuranceAmount] ?? throw UnsupportedInsuranceAmountException::forAmount($insuranceAmount);
    }

    /**
     * @return list<int>
     */
    public function insuranceAmounts(): array
    {
        return array_keys($this->coefficients);
    }
}
