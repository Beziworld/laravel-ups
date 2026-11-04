<?php

declare(strict_types=1);

namespace Beziworld\Ups\Exceptions;

use Throwable;

/**
 * Raised when UPS rejects a request, returns an unexpected document or cannot be reached.
 *
 * errors() lists the {code, message} pairs of the UPS error envelope
 * ({"response": {"errors": [...]}}); errorCode() returns the first code.
 */
final class ApiException extends UpsException
{
    /**
     * @param list<array{code: ?string, message: string}> $errors
     */
    public function __construct(
        string $message,
        private readonly ?int $httpStatus = null,
        private readonly array $errors = [],
        private readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public static function fromResponse(array $payload, int $httpStatus, ?int $retryAfter = null): self
    {
        $errors = self::parseErrors($payload);
        $summary = implode('; ', array_map(static fn(array $error): string => ($error['code'] !== null ? $error['code'] . ' ' : '') . $error['message'], $errors));

        return new self(sprintf('UPS request failed (HTTP %d)%s', $httpStatus, $summary !== '' ? ': ' . $summary : '.'), $httpStatus, $errors, $retryAfter);
    }

    public static function transport(Throwable $previous): self
    {
        return new self('Could not connect to UPS: ' . $previous->getMessage(), previous: $previous);
    }

    public static function malformed(string $what): self
    {
        return new self(sprintf('UPS returned an unexpected response: %s.', $what));
    }

    /**
     * Extracts {code, message} pairs from the UPS error envelope.
     *
     * @param array<array-key, mixed> $payload
     * @return list<array{code: ?string, message: string}>
     */
    public static function parseErrors(array $payload): array
    {
        $response = is_array($payload['response'] ?? null) ? $payload['response'] : $payload;
        $errors = is_array($response['errors'] ?? null) ? $response['errors'] : [];
        $parsed = [];

        foreach ($errors as $error) {
            if (is_array($error)) {
                $parsed[] = [
                    'code' => is_scalar($error['code'] ?? null) ? (string) $error['code'] : null,
                    'message' => is_scalar($error['message'] ?? null) ? (string) $error['message'] : 'Unknown error',
                ];
            }
        }

        return $parsed;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * @return list<array{code: ?string, message: string}>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function errorCode(): ?string
    {
        return $this->errors[0]['code'] ?? null;
    }

    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function isRateLimited(): bool
    {
        return $this->httpStatus === 429;
    }

    public function isNotFound(): bool
    {
        return $this->httpStatus === 404;
    }
}
