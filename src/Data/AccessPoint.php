<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Support\Payload;

/**
 * UPS Access Point or other UPS location returned by the Locator API.
 *
 * id is the public Access Point ID used for Access Point delivery
 * (ShipmentBuilder::toAccessPoint()); locationId is the internal UPS id.
 */
final readonly class AccessPoint
{
    /**
     * @param list<string> $phones
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?string $id,
        public ?string $locationId,
        public ?string $name,
        public ?string $addressLine,
        public ?string $city,
        public ?string $stateCode,
        public ?string $postalCode,
        public ?string $countryCode,
        public ?float $latitude,
        public ?float $longitude,
        public ?float $distance,
        public ?string $distanceUnit,
        public array $phones,
        public ?string $openingHours,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data A DropLocation container.
     */
    public static function fromArray(array $data): self
    {
        $number = static fn(?string $value): ?float => is_numeric($value) ? (float) $value : null;
        $phones = Payload::get($data, 'PhoneNumber');

        return new self(
            id: Payload::string($data, 'AccessPointInformation.PublicAccessPointID'),
            locationId: Payload::string($data, 'LocationID'),
            name: Payload::string($data, 'AddressKeyFormat.ConsigneeName'),
            addressLine: Payload::string($data, 'AddressKeyFormat.AddressLine'),
            city: Payload::string($data, 'AddressKeyFormat.PoliticalDivision2'),
            stateCode: Payload::string($data, 'AddressKeyFormat.PoliticalDivision1'),
            postalCode: Payload::string($data, 'AddressKeyFormat.PostcodePrimaryLow'),
            countryCode: Payload::string($data, 'AddressKeyFormat.CountryCode'),
            latitude: $number(Payload::string($data, 'Geocode.Latitude')),
            longitude: $number(Payload::string($data, 'Geocode.Longitude')),
            distance: $number(Payload::string($data, 'Distance.Value')),
            distanceUnit: Payload::string($data, 'Distance.UnitOfMeasurement.Code'),
            phones: is_array($phones) ? array_values(array_map(strval(...), array_filter($phones, is_scalar(...)))) : (is_scalar($phones) ? [(string) $phones] : []),
            openingHours: Payload::string($data, 'StandardHoursOfOperation'),
            raw: $data,
        );
    }

    /**
     * Address of the location as a Party, for ShipmentBuilder::toAccessPoint().
     */
    public function toParty(): Party
    {
        return new Party(
            name: $this->name ?? 'UPS Access Point',
            address: $this->addressLine ?? '',
            city: $this->city ?? '',
            postalCode: $this->postalCode ?? '',
            countryCode: $this->countryCode ?? '',
            stateCode: $this->stateCode,
        );
    }
}
