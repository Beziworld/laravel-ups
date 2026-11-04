<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use DateTimeInterface;

/**
 * Customs declaration printed by UPS as a commercial invoice (international form type 01).
 */
final readonly class Customs
{
    /**
     * @param list<CustomsItem> $items
     * @param string $reasonForExport SALE, GIFT, SAMPLE, RETURN, REPAIR or INTERCOMPANYDATA.
     * @param string|null $termsOfShipment Incoterm, e.g. DAP or DDP.
     * @param Party|null $soldTo Buyer; the recipient when null.
     */
    public function __construct(
        public array $items,
        public string $currency,
        public ?string $invoiceNumber = null,
        public ?DateTimeInterface $invoiceDate = null,
        public string $reasonForExport = 'SALE',
        public ?string $termsOfShipment = null,
        public ?string $comments = null,
        public ?Party $soldTo = null,
        public ?string $freightCharges = null,
        public ?string $insuranceCharges = null,
        public ?string $declarationStatement = null,
    ) {}

    /**
     * Total value of the invoice lines.
     */
    public function total(): Money
    {
        $total = 0.0;

        foreach ($this->items as $item) {
            $total += $item->quantity * (float) $item->unitValue;
        }

        return Money::of($total, $this->currency);
    }
}
