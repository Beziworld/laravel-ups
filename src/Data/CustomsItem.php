<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

/**
 * One commercial invoice line.
 */
final readonly class CustomsItem
{
    /**
     * @param string $unitValue Price of a single unit, as a decimal string, in the invoice currency.
     * @param string $unit UPS unit of measurement code, e.g. PCS, PRS, KGS.
     */
    public function __construct(
        public string $description,
        public int $quantity,
        public string $unitValue,
        public ?string $hsCode = null,
        public ?string $originCountry = null,
        public ?string $partNumber = null,
        public string $unit = 'PCS',
        public ?float $weight = null,
    ) {}
}
