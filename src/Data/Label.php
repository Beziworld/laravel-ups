<?php

declare(strict_types=1);

namespace Beziworld\Ups\Data;

use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Support\Payload;

/**
 * Decoded package label.
 *
 * The content property holds the binary image (GIF, PDF) or the printer
 * commands (ZPL, EPL, SPL); html holds the decoded HTML page that UPS
 * returns together with GIF labels.
 */
final readonly class Label
{
    public function __construct(
        public string $trackingNumber,
        public string $format,
        public string $content,
        public ?string $html = null,
    ) {}

    /**
     * @param array<array-key, mixed> $image A ShippingLabel or LabelImage container.
     *
     * @throws ApiException When the image is missing or is not valid base64.
     */
    public static function fromUps(string $trackingNumber, array $image): self
    {
        $encoded = Payload::string($image, 'GraphicImage') ?? throw ApiException::malformed('label ' . $trackingNumber . ' has no GraphicImage');
        $html = Payload::string($image, 'HTMLImage');

        return new self(
            trackingNumber: $trackingNumber,
            format: strtoupper(Payload::string($image, 'ImageFormat.Code') ?? Payload::string($image, 'LabelImageFormat.Code') ?? 'GIF'),
            content: Payload::decode($encoded) ?? throw ApiException::malformed('label ' . $trackingNumber . ' is not valid base64'),
            html: $html !== null ? Payload::decode($html) : null,
        );
    }

    public function labelFormat(): ?LabelFormat
    {
        return LabelFormat::tryFrom($this->format);
    }

    public function extension(): string
    {
        return $this->labelFormat()?->extension() ?? strtolower($this->format);
    }

    public function mimeType(): string
    {
        return $this->labelFormat()?->mimeType() ?? 'application/octet-stream';
    }

    public function base64(): string
    {
        return base64_encode($this->content);
    }
}
