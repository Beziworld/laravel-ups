<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Enums\Packaging;

/**
 * One package of a shipment.
 *
 * Weight and dimensions are expressed in the unit system of the connection
 * (kilograms and centimetres for "metric", pounds and inches for "imperial").
 */
final readonly class Parcel
{
    public function __construct(
        public float $weight,
        public ?float $length = null,
        public ?float $width = null,
        public ?float $height = null,
        public ?string $description = null,
        public ?string $reference = null,
        public ?Money $declaredValue = null,
        public Packaging|string $packaging = Packaging::CustomerSupplied,
    ) {}

    public function hasDimensions(): bool
    {
        return $this->length !== null && $this->width !== null && $this->height !== null;
    }

    public function packagingCode(): string
    {
        return $this->packaging instanceof Packaging ? $this->packaging->value : $this->packaging;
    }
}
