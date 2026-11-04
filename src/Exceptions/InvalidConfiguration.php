<?php

declare(strict_types=1);

namespace Beziworld\Ups\Exceptions;

/**
 * Raised when the package configuration or a request built by the application is incomplete.
 */
final class InvalidConfiguration extends UpsException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('UPS %s is not configured. Set %s in the environment.', $key, $env));
    }

    public static function unknownConnection(string $name): self
    {
        return new self(sprintf('UPS connection "%s" is not defined in config/ups.php.', $name));
    }

    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
