<?php

declare(strict_types=1);

namespace App\TravelInsurance\Domain;

use App\TravelInsurance\Domain\Exception\UnsupportedCurrencyException;

/**
 * Currencies a policy can be issued in. The only source of truth for currency validation.
 */
final readonly class SupportedCurrencies
{
    /** @var list<string> */
    private array $codes;

    /**
     * @param list<string> $codes ISO 4217 alphabetic codes, e.g. "EUR"
     */
    public function __construct(array $codes)
    {
        if ([] === $codes) {
            throw new \InvalidArgumentException('At least one currency must be supported.');
        }

        foreach ($codes as $code) {
            if (1 !== preg_match('/^[A-Z]{3}$/', $code)) {
                throw new \InvalidArgumentException(\sprintf('Invalid currency code "%s": expected 3 uppercase letters.', $code));
            }
        }

        $this->codes = array_values(array_unique($codes));
    }

    public function supports(string $currency): bool
    {
        return \in_array($currency, $this->codes, true);
    }

    /**
     * @throws UnsupportedCurrencyException
     */
    public function assertSupported(string $currency): void
    {
        if (!$this->supports($currency)) {
            throw UnsupportedCurrencyException::forCurrency($currency);
        }
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return $this->codes;
    }
}
