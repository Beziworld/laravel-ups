<?php

declare(strict_types=1);

namespace Beziworld\Ups\Events;

use Beziworld\Ups\Data\TrackedPackage;
use Beziworld\Ups\Data\TrackingEvent;

/**
 * Dispatched by the tracking poller when the status of a package differs from the last one seen.
 *
 * $previousStatus is null when the package is seen for the first time.
 * Status values are UPS status codes (for example "011" for delivered),
 * or the status type letter when UPS returns no code.
 */
final readonly class ShipmentStatusChanged
{
    public function __construct(
        public string $trackingNumber,
        public TrackingEvent $event,
        public ?string $previousStatus,
        public string $status,
        public TrackedPackage $package,
        public string $connection = 'default',
    ) {}
}
