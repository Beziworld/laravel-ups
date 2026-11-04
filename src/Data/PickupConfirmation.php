<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Support\Payload;

/**
 * Scheduled pickup; keep the PRN (pickup request number) to cancel it.
 */
final readonly class PickupConfirmation
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $prn,
        public ?string $rateStatus,
        public ?Money $totalCharge,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $response = Payload::array($data, 'PickupCreationResponse');
        $value = Payload::string($response, 'RateResult.GrandTotalOfAllCharge');
        $currency = Payload::string($response, 'RateResult.CurrencyCode');

        return new self(
            prn: Payload::string($response, 'PRN') ?? throw ApiException::malformed('PRN is missing'),
            rateStatus: Payload::string($response, 'RateStatus.Code'),
            totalCharge: $value !== null && $currency !== null && is_numeric($value) ? Money::of($value, $currency) : null,
            raw: $data,
        );
    }
}
