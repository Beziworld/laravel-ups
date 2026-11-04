<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Enums\Service;
use Beziworld\Ups\Support\Payload;

/**
 * Price of one UPS service for a shipment.
 */
final readonly class Rate
{
    /**
     * @param list<string> $alerts
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $serviceCode,
        public ?string $serviceName,
        public Money $total,
        public ?Money $negotiatedTotal,
        public ?string $billingWeight,
        public ?int $businessDaysInTransit,
        public ?string $deliveryByTime,
        public array $alerts,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data A RatedShipment container.
     */
    public static function fromArray(array $data): ?self
    {
        $code = Payload::string($data, 'Service.Code');
        $total = Money::fromUps(Payload::array($data, 'TotalCharges'));

        if ($code === null || $total === null) {
            return null;
        }

        $days = Payload::string($data, 'GuaranteedDelivery.BusinessDaysInTransit')
            ?? Payload::string($data, 'TimeInTransit.ServiceSummary.EstimatedArrival.BusinessDaysInTransit');
        $weight = Payload::string($data, 'BillingWeight.Weight');
        $alerts = [];

        foreach (Payload::items($data, 'RatedShipmentAlert') as $alert) {
            $description = Payload::string($alert, 'Description');

            if ($description !== null) {
                $alerts[] = trim((Payload::string($alert, 'Code') ?? '') . ' ' . $description);
            }
        }

        return new self(
            serviceCode: $code,
            serviceName: Service::labelFor($code),
            total: $total,
            negotiatedTotal: Money::fromUps(Payload::array($data, 'NegotiatedRateCharges.TotalCharge')),
            billingWeight: $weight !== null ? trim($weight . ' ' . Payload::string($data, 'BillingWeight.UnitOfMeasurement.Code')) : null,
            businessDaysInTransit: is_numeric($days) ? (int) $days : null,
            deliveryByTime: Payload::string($data, 'GuaranteedDelivery.DeliveryByTime'),
            alerts: $alerts,
            raw: $data,
        );
    }

    /**
     * The negotiated (account) price when UPS returned one, otherwise the published price.
     */
    public function price(): Money
    {
        return $this->negotiatedTotal ?? $this->total;
    }

    public function service(): ?Service
    {
        return Service::tryFrom($this->serviceCode);
    }
}
