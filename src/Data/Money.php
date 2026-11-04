<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Support\Payload;

/**
 * Monetary amount as a decimal string with its ISO 4217 currency.
 */
final readonly class Money
{
    public function __construct(
        public string $amount,
        public string $currency,
    ) {}

    public static function of(float|int|string $amount, string $currency): self
    {
        return new self(number_format((float) $amount, 2, '.', ''), strtoupper($currency));
    }

    /**
     * Reads a UPS {CurrencyCode, MonetaryValue} container.
     *
     * @param array<array-key, mixed> $data
     */
    public static function fromUps(array $data): ?self
    {
        $value = Payload::string($data, 'MonetaryValue');
        $currency = Payload::string($data, 'CurrencyCode');

        return $value !== null && $currency !== null && is_numeric($value) ? self::of($value, $currency) : null;
    }

    /**
     * @return array{CurrencyCode: string, MonetaryValue: string}
     */
    public function toUps(): array
    {
        return ['CurrencyCode' => $this->currency, 'MonetaryValue' => $this->amount];
    }

    public function __toString(): string
    {
        return $this->amount . ' ' . $this->currency;
    }
}
