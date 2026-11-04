<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Enums\Service;

/**
 * Number of packages of one service collected by a pickup.
 */
final readonly class PickupPiece
{
    /**
     * @param string $containerCode 01 package, 02 UPS letter, 03 pallet.
     */
    public function __construct(
        public Service|string $service,
        public int $quantity,
        public string $destinationCountryCode,
        public string $containerCode = '01',
    ) {}

    /**
     * Three-digit pickup service code (for example 011 for UPS Standard).
     */
    public function serviceCode(): string
    {
        return str_pad($this->service instanceof Service ? $this->service->value : $this->service, 3, '0', STR_PAD_LEFT);
    }
}
