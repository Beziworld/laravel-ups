<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Support\Payload;

/**
 * Result of street level address validation and classification.
 */
final readonly class AddressValidationResult
{
    /**
     * @param list<AddressCandidate> $candidates
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public bool $valid,
        public bool $ambiguous,
        public bool $noCandidates,
        public ?string $classification,
        public array $candidates,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = Payload::array($data, 'XAVResponse');

        return new self(
            valid: Payload::has($response, 'ValidAddressIndicator'),
            ambiguous: Payload::has($response, 'AmbiguousAddressIndicator'),
            noCandidates: Payload::has($response, 'NoCandidatesIndicator'),
            classification: AddressCandidate::classification(Payload::string($response, 'AddressClassification.Code')),
            candidates: array_map(AddressCandidate::fromArray(...), Payload::items($response, 'Candidate')),
            raw: $data,
        );
    }

    public function isResidential(): bool
    {
        return $this->classification === 'residential';
    }

    public function bestCandidate(): ?AddressCandidate
    {
        return $this->candidates[0] ?? null;
    }
}
