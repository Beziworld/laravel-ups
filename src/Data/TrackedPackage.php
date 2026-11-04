<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Enums\TrackingStatus;
use Beziworld\Ups\Support\Payload;
use Carbon\CarbonImmutable;

/**
 * Tracking state of one package with its events, newest first.
 */
final readonly class TrackedPackage
{
    /**
     * @param list<TrackingEvent> $events
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $trackingNumber,
        public TrackingStatus $status,
        public ?string $statusType,
        public ?string $statusCode,
        public ?string $statusDescription,
        public ?string $serviceName,
        public ?CarbonImmutable $deliveredAt,
        public ?CarbonImmutable $expectedDelivery,
        public ?string $receivedBy,
        public array $events,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data A package item of the Track API response.
     */
    public static function fromArray(array $data, string $timezone = 'UTC'): self
    {
        $events = array_map(static fn(array $activity): TrackingEvent => TrackingEvent::fromArray($activity, $timezone), Payload::items($data, 'activity'));
        usort($events, static fn(TrackingEvent $a, TrackingEvent $b): int => ($b->occurredAt?->getTimestamp() ?? 0) <=> ($a->occurredAt?->getTimestamp() ?? 0));

        $type = Payload::string($data, 'currentStatus.type') ?? $events[0]->type ?? null;
        $deliveredAt = null;
        $expected = null;

        foreach (Payload::items($data, 'deliveryDate') as $date) {
            $parsed = TrackingEvent::parseTime(Payload::string($date, 'date'), Payload::string($data, 'deliveryTime.endTime'), $timezone);

            match (Payload::string($date, 'type')) {
                'DEL' => $deliveredAt = $parsed,
                'SDD', 'RDD' => $expected = $parsed,
                default => null,
            };
        }

        $status = TrackingStatus::fromType($type);

        if ($deliveredAt === null && $status === TrackingStatus::Delivered) {
            foreach ($events as $event) {
                if ($event->isDelivered()) {
                    $deliveredAt = $event->occurredAt;

                    break;
                }
            }
        }

        return new self(
            trackingNumber: Payload::string($data, 'trackingNumber') ?? '',
            status: $status,
            statusType: $type,
            statusCode: Payload::string($data, 'currentStatus.code'),
            statusDescription: Payload::string($data, 'currentStatus.description') ?? $events[0]->description ?? null,
            serviceName: Payload::string($data, 'service.description'),
            deliveredAt: $deliveredAt,
            expectedDelivery: $expected,
            receivedBy: Payload::string($data, 'deliveryInformation.receivedBy'),
            events: $events,
            raw: $data,
        );
    }

    public function isDelivered(): bool
    {
        return $this->status === TrackingStatus::Delivered;
    }

    public function latestEvent(): ?TrackingEvent
    {
        return $this->events[0] ?? null;
    }
}
