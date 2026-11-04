<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Support\Payload;

/**
 * Outcome of a void (cancel) request.
 */
final readonly class VoidResult
{
    /**
     * @param array<string, bool> $packages Tracking number => voided.
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $shipmentId,
        public bool $voided,
        public ?string $status,
        public array $packages,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(string $shipmentId, array $data): self
    {
        $response = Payload::array($data, 'VoidShipmentResponse');
        $packages = [];

        foreach (Payload::items($response, 'PackageLevelResults') as $package) {
            $number = Payload::string($package, 'TrackingNumber');

            if ($number !== null) {
                $packages[$number] = Payload::string($package, 'Status.Code') === '1';
            }
        }

        return new self(
            shipmentId: $shipmentId,
            voided: Payload::string($response, 'SummaryResult.Status.Code') === '1',
            status: Payload::string($response, 'SummaryResult.Status.Description'),
            packages: $packages,
            raw: $data,
        );
    }
}
