<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Enums\TrackingStatus;
use Beziworld\Ups\Support\Payload;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * One scan or status change of a package.
 *
 * occurredAt carries the local time of the scan with the UTC offset
 * reported by UPS (gmtOffset); without an offset the time is read in the
 * configured time zone.
 */
final readonly class TrackingEvent
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public ?CarbonImmutable $occurredAt,
        public ?string $type,
        public ?string $code,
        public ?string $statusCode,
        public ?string $description,
        public ?string $city,
        public ?string $stateProvince,
        public ?string $postalCode,
        public ?string $countryCode,
        public array $raw,
    ) {}

    /**
     * @param array<array-key, mixed> $data An activity item.
     */
    public static function fromArray(array $data, string $timezone = 'UTC'): self
    {
        return new self(
            occurredAt: self::parseTime(Payload::string($data, 'date'), Payload::string($data, 'time'), Payload::string($data, 'gmtOffset') ?? $timezone),
            type: Payload::string($data, 'status.type'),
            code: Payload::string($data, 'status.code'),
            statusCode: Payload::string($data, 'status.statusCode'),
            description: Payload::string($data, 'status.description'),
            city: Payload::string($data, 'location.address.city'),
            stateProvince: Payload::string($data, 'location.address.stateProvince'),
            postalCode: Payload::string($data, 'location.address.postalCode'),
            countryCode: Payload::string($data, 'location.address.countryCode') ?? Payload::string($data, 'location.address.country'),
            raw: $data,
        );
    }

    public function status(): TrackingStatus
    {
        return TrackingStatus::fromType($this->type);
    }

    public function isDelivered(): bool
    {
        return $this->status() === TrackingStatus::Delivered;
    }

    public function isException(): bool
    {
        return $this->status() === TrackingStatus::Exception;
    }

    /**
     * Parses a UPS date (YYYYMMDD) and time (HHMMSS) pair.
     */
    public static function parseTime(?string $date, ?string $time, string $timezone): ?CarbonImmutable
    {
        if ($date === null || preg_match('/^\d{8}$/', $date) !== 1) {
            return null;
        }

        $time = str_pad(preg_replace('/\D/', '', $time ?? '') ?? '', 6, '0', STR_PAD_LEFT);

        try {
            $parsed = CarbonImmutable::createFromFormat('YmdHis', $date . substr($time, 0, 6), $timezone);
        } catch (Throwable) {
            return null;
        }

        return $parsed instanceof CarbonImmutable ? $parsed : null;
    }
}
