<?php

declare(strict_types=1);

namespace Beziworld\Ups\Enums;

/**
 * Label image formats.
 *
 * The Shipping API issues GIF, ZPL, EPL and SPL labels; PDF is available
 * through label recovery only.
 */
enum LabelFormat: string
{
    case Gif = 'GIF';
    case Zpl = 'ZPL';
    case Epl = 'EPL';
    case Spl = 'SPL';
    case Pdf = 'PDF';

    public function isThermal(): bool
    {
        return in_array($this, [self::Zpl, self::Epl, self::Spl], true);
    }

    public function extension(): string
    {
        return strtolower($this->value);
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Gif => 'image/gif',
            self::Pdf => 'application/pdf',
            default => 'text/plain',
        };
    }
}
