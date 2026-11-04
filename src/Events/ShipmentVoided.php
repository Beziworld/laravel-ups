<?php

declare(strict_types=1);

namespace Beziworld\Ups\Events;

use Beziworld\Ups\Data\VoidResult;

/**
 * Dispatched after a shipment has been voided through the given connection.
 */
final readonly class ShipmentVoided
{
    public function __construct(
        public string $connection,
        public VoidResult $result,
    ) {}
}
