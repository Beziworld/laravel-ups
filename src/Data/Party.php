<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Beziworld\Ups\Support\Payload;

/**
 * Shipper, recipient or pickup location: contact details with a postal address.
 *
 * UPS accepts up to three address lines of 35 characters; names longer
 * than 35 characters are rejected by the API, not truncated by this class.
 */
final readonly class Party
{
    /** @var list<string> */
    public array $addressLines;

    /**
     * @param string|list<string> $address Street address; an array for up to three lines.
     */
    public function __construct(
        public string $name,
        string|array $address,
        public string $city,
        public string $postalCode,
        public string $countryCode,
        public ?string $attentionName = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $stateCode = null,
        public bool $residential = false,
        public ?string $taxId = null,
    ) {
        $this->addressLines = array_values(array_filter(array_map(trim(...), is_array($address) ? $address : [$address]), static fn(string $line): bool => $line !== ''));
    }

    /**
     * Builds a party from a configuration array (snake_case keys).
     *
     * @param array<array-key, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $required = static fn(string $key): string => Payload::string($config, $key) ?? throw InvalidConfiguration::invalid(sprintf('UPS party is missing "%s".', $key));
        $address = $config['address'] ?? $config['address_line'] ?? null;

        return new self(
            name: $required('name'),
            address: is_array($address) ? array_values(array_map(strval(...), array_filter($address, is_scalar(...)))) : (is_scalar($address) ? (string) $address : throw InvalidConfiguration::invalid('UPS party is missing "address".')),
            city: $required('city'),
            postalCode: $required('postal_code'),
            countryCode: strtoupper($required('country_code')),
            attentionName: Payload::string($config, 'attention_name'),
            phone: Payload::string($config, 'phone'),
            email: Payload::string($config, 'email'),
            stateCode: Payload::string($config, 'state_code'),
            residential: filter_var($config['residential'] ?? false, FILTER_VALIDATE_BOOL),
            taxId: Payload::string($config, 'tax_id'),
        );
    }

    /**
     * UPS Address container.
     *
     * @return array<string, mixed>
     */
    public function toUpsAddress(bool $withResidentialIndicator = false): array
    {
        return Payload::clean([
            'AddressLine' => array_slice($this->addressLines, 0, 3),
            'City' => $this->city,
            'StateProvinceCode' => $this->stateCode,
            'PostalCode' => $this->postalCode,
            'CountryCode' => strtoupper($this->countryCode),
            'ResidentialAddressIndicator' => $withResidentialIndicator && $this->residential ? '' : null,
        ]);
    }

    /**
     * UPS Shipper, ShipTo or ShipFrom container.
     *
     * @return array<string, mixed>
     */
    public function toUps(bool $withResidentialIndicator = false): array
    {
        return Payload::clean([
            'Name' => $this->name,
            'AttentionName' => $this->attentionName ?? $this->name,
            'TaxIdentificationNumber' => $this->taxId,
            'Phone' => $this->phone !== null ? ['Number' => self::digits($this->phone)] : null,
            'EMailAddress' => $this->email,
            'Address' => $this->toUpsAddress($withResidentialIndicator),
        ]);
    }

    private static function digits(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        return $digits !== null && $digits !== '' ? $digits : $phone;
    }
}
