<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Support\Payload;

/**
 * Address suggested by UPS address validation.
 */
final readonly class AddressCandidate
{
    /**
     * @param list<string> $addressLines
     */
    public function __construct(
        public array $addressLines,
        public ?string $city,
        public ?string $stateCode,
        public ?string $postalCode,
        public ?string $postalCodeExtension,
        public string $countryCode,
        public ?string $classification,
    ) {}

    /**
     * @param array<array-key, mixed> $data A Candidate container.
     */
    public static function fromArray(array $data): self
    {
        $lines = Payload::get($data, 'AddressKeyFormat.AddressLine');

        return new self(
            addressLines: is_array($lines) ? array_values(array_map(strval(...), array_filter($lines, is_scalar(...)))) : (is_scalar($lines) ? [(string) $lines] : []),
            city: Payload::string($data, 'AddressKeyFormat.PoliticalDivision2'),
            stateCode: Payload::string($data, 'AddressKeyFormat.PoliticalDivision1'),
            postalCode: Payload::string($data, 'AddressKeyFormat.PostcodePrimaryLow'),
            postalCodeExtension: Payload::string($data, 'AddressKeyFormat.PostcodeExtendedLow'),
            countryCode: Payload::string($data, 'AddressKeyFormat.CountryCode') ?? '',
            classification: self::classification(Payload::string($data, 'AddressClassification.Code')),
        );
    }

    /**
     * Maps the UPS classification code (0, 1, 2) to a word.
     */
    public static function classification(?string $code): ?string
    {
        return match ($code) {
            '0' => 'unclassified',
            '1' => 'commercial',
            '2' => 'residential',
            default => null,
        };
    }
}
