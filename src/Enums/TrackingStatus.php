<?php

declare(strict_types=1);

namespace Beziworld\Ups\Enums;

/**
 * Normalised package status derived from the UPS status type letter.
 */
enum TrackingStatus: string
{
    case LabelCreated = 'label_created';
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case Exception = 'exception';
    case Unknown = 'unknown';

    public static function fromType(?string $type): self
    {
        return match (strtoupper((string) $type)) {
            'M' => self::LabelCreated,
            'P' => self::PickedUp,
            'I' => self::InTransit,
            'D' => self::Delivered,
            'X' => self::Exception,
            default => self::Unknown,
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Delivered;
    }
}
