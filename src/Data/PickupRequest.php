<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use DateTimeInterface;

/**
 * On-call pickup request.
 *
 * Times are local to the pickup address, in HH:MM or HHMM format.
 */
final readonly class PickupRequest
{
    /**
     * @param list<PickupPiece> $pieces
     * @param list<string> $trackingNumbers
     * @param string $paymentMethod 00 no payment needed, 01 shipper account, 02 charge card, 03 tracking number, 04 check, 05 cash, 06 PayPal.
     */
    public function __construct(
        public DateTimeInterface $date,
        public string $readyTime,
        public string $closeTime,
        public array $pieces,
        public ?Party $address = null,
        public ?float $totalWeight = null,
        public bool $overweight = false,
        public string $paymentMethod = '01',
        public bool $rate = false,
        public ?string $specialInstruction = null,
        public ?string $reference = null,
        public array $trackingNumbers = [],
        public ?string $floor = null,
        public ?string $room = null,
        public ?string $pickupPoint = null,
    ) {}
}
