<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Support\Payload;

/**
 * Shipment created by the Shipping API with its decoded labels and documents.
 */
final readonly class ShipmentResult
{
    /**
     * @param list<string> $trackingNumbers
     * @param list<Label> $labels
     * @param list<Document> $documents
     * @param list<string> $alerts
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $shipmentId,
        public array $trackingNumbers,
        public array $labels,
        public array $documents,
        public ?Money $totalCharges,
        public ?Money $negotiatedCharges,
        public ?string $billingWeight,
        public array $alerts,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data Decoded response body.
     */
    public static function fromArray(array $data): self
    {
        $results = Payload::array($data, 'ShipmentResponse.ShipmentResults');
        $shipmentId = Payload::string($results, 'ShipmentIdentificationNumber') ?? throw ApiException::malformed('ShipmentIdentificationNumber is missing');
        $packages = Payload::items($results, 'PackageResults');
        $trackingNumbers = [];
        $labels = [];
        $documents = [];

        foreach ($packages as $package) {
            $number = Payload::string($package, 'TrackingNumber');

            if ($number === null) {
                continue;
            }

            $trackingNumbers[] = $number;

            if (is_array($package['ShippingLabel'] ?? null)) {
                $labels[] = Label::fromUps($number, $package['ShippingLabel']);
            }
        }

        $forms = [Payload::array($results, 'Form')];

        foreach ($packages as $package) {
            $forms[] = Payload::array($package, 'Form');
        }

        foreach ($forms as $form) {
            if ($form !== [] && ($document = Document::fromUps($form)) !== null) {
                $documents[] = $document;
            }
        }

        $billingWeight = Payload::string($results, 'BillingWeight.Weight');
        $unit = Payload::string($results, 'BillingWeight.UnitOfMeasurement.Code');

        return new self(
            shipmentId: $shipmentId,
            trackingNumbers: $trackingNumbers,
            labels: $labels,
            documents: $documents,
            totalCharges: Money::fromUps(Payload::array($results, 'ShipmentCharges.TotalCharges')),
            negotiatedCharges: Money::fromUps(Payload::array($results, 'NegotiatedRateCharges.TotalCharge')),
            billingWeight: $billingWeight !== null ? trim($billingWeight . ' ' . $unit) : null,
            alerts: self::alerts(Payload::array($data, 'ShipmentResponse.Response')),
            raw: $data,
        );
    }

    /**
     * Label of the given package; the first label when no tracking number is given.
     */
    public function label(?string $trackingNumber = null): ?Label
    {
        foreach ($this->labels as $label) {
            if ($trackingNumber === null || $label->trackingNumber === $trackingNumber) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Alert messages ("code description") of a UPS Response container.
     *
     * @param array<array-key, mixed> $response
     * @return list<string>
     */
    public static function alerts(array $response): array
    {
        $alerts = [];

        foreach (Payload::items($response, 'Alert') as $alert) {
            $description = Payload::string($alert, 'Description');

            if ($description !== null) {
                $alerts[] = trim((Payload::string($alert, 'Code') ?? '') . ' ' . $description);
            }
        }

        return $alerts;
    }
}
