<?php

declare(strict_types=1);

namespace Beziworld\Ups\Facades;

use Beziworld\Ups\UpsManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Ups\UpsClient connection(?string $name = null)
 * @method static \Beziworld\Ups\UpsClient using(\Beziworld\Ups\UpsConfig|array<string, mixed> $config, string $name = 'runtime')
 * @method static string getDefaultConnection()
 * @method static list<string> connectionNames()
 * @method static void purge(?string $name = null)
 * @method static \Beziworld\Ups\UpsConfig config()
 * @method static string connectionName()
 * @method static \Beziworld\Ups\Shipments\ShipmentBuilder shipment()
 * @method static \Beziworld\Ups\Data\ShipmentResult createShipment(\Beziworld\Ups\Shipments\ShipmentBuilder|array<string, mixed> $shipment)
 * @method static \Beziworld\Ups\Data\VoidResult voidShipment(string $shipmentId, list<string> $trackingNumbers = [])
 * @method static list<\Beziworld\Ups\Data\Label> recoverLabel(string $trackingNumber, \Beziworld\Ups\Enums\LabelFormat $format = \Beziworld\Ups\Enums\LabelFormat::Pdf)
 * @method static \Beziworld\Ups\Data\Rate rate(\Beziworld\Ups\Shipments\ShipmentBuilder|array<string, mixed> $shipment)
 * @method static list<\Beziworld\Ups\Data\Rate> shop(\Beziworld\Ups\Shipments\ShipmentBuilder|array<string, mixed> $shipment)
 * @method static \Beziworld\Ups\Data\TrackedPackage track(string $trackingNumber, bool $withMilestones = false)
 * @method static list<\Beziworld\Ups\Data\TrackedPackage> trackShipment(string $trackingNumber, bool $withMilestones = false)
 * @method static list<\Beziworld\Ups\Data\TrackedPackage> trackByReference(string $reference, ?\DateTimeInterface $from = null, ?\DateTimeInterface $to = null, ?string $destinationCountry = null, ?string $destinationPostalCode = null)
 * @method static \Beziworld\Ups\Data\AddressValidationResult validateAddress(\Beziworld\Ups\Data\Party $address, bool $classify = true, int $maxCandidates = 15)
 * @method static list<\Beziworld\Ups\Data\AccessPoint> accessPoints(\Beziworld\Ups\Data\Party $near, int $limit = 10, int $radius = 25)
 * @method static list<\Beziworld\Ups\Data\AccessPoint> accessPointsNear(float $latitude, float $longitude, string $countryCode, int $limit = 10, int $radius = 25)
 * @method static \Beziworld\Ups\Data\AccessPoint|null accessPoint(string $id, string $countryCode)
 * @method static \Beziworld\Ups\Data\PickupConfirmation schedulePickup(\Beziworld\Ups\Data\PickupRequest $pickup)
 * @method static void cancelPickup(string $prn)
 * @method static list<string> uploadDocuments(list<\Beziworld\Ups\Data\PaperlessDocument> $documents)
 * @method static string|null attachDocuments(list<string> $documentIds, string $shipmentId, \DateTimeInterface $shippedAt, list<string> $trackingNumbers = [])
 * @method static void deleteDocument(string $documentId)
 * @method static array<array-key, mixed> request(string $method, string $path, array<string, mixed> $body = [], array<string, string> $query = [], bool $write = true)
 * @method static string accessToken()
 * @method static void forgetToken()
 *
 * @see \Beziworld\Ups\UpsManager
 * @see \Beziworld\Ups\UpsClient
 */
final class Ups extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return UpsManager::class;
    }
}
