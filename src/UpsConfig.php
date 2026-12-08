<?php

declare(strict_types=1);

namespace Beziworld\Ups;

use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Beziworld\Ups\Support\Payload;
use Beziworld\Ups\Support\RetryPolicy;

/**
 * Validated, immutable configuration of one UPS connection (account).
 */
final readonly class UpsConfig
{
    public const string UNITS_METRIC = 'metric';

    public const string UNITS_IMPERIAL = 'imperial';

    /**
     * API versions of the wrapped endpoints, as published in the UPS OpenAPI specifications.
     */
    public const array DEFAULT_VERSIONS = [
        'ship' => 'v2409',
        'void' => 'v2409',
        'label_recovery' => 'v1',
        'rating' => 'v2409',
        'tracking' => 'v1',
        'address_validation' => 'v2',
        'locator' => 'v3',
        'pickup' => 'v2409',
        'paperless' => 'v2',
    ];

    /**
     * @param int $retries Additional attempts of requests that are safe to repeat (retry.attempts minus one).
     * @param int $retryDelayMs Delay before the first retry in milliseconds, doubled for every next one.
     * @param array<string, string> $versions
     */
    public function __construct(
        public string $clientId,
        #[\SensitiveParameter]
        public string $clientSecret,
        public ?string $accountNumber = null,
        public bool $sandbox = false,
        public ?Party $shipper = null,
        public string $units = self::UNITS_METRIC,
        public LabelFormat $labelFormat = LabelFormat::Gif,
        public string $locale = 'en_US',
        public string $timezone = 'UTC',
        public string $transactionSource = 'beziworld-laravel-ups',
        public int $timeout = 30,
        public int $retries = 2,
        public int $retryDelayMs = 200,
        public ?string $cacheStore = null,
        public string $cachePrefix = 'ups',
        public array $versions = self::DEFAULT_VERSIONS,
    ) {}

    /**
     * @param array<string, mixed> $config
     *
     * @throws InvalidConfiguration When credentials or options are invalid.
     */
    public static function fromArray(array $config): self
    {
        $units = Payload::string($config, 'units') ?? self::UNITS_METRIC;

        if (! in_array($units, [self::UNITS_METRIC, self::UNITS_IMPERIAL], true)) {
            throw InvalidConfiguration::invalid(sprintf('UPS units must be "metric" or "imperial", "%s" given.', $units));
        }

        $format = Payload::string($config, 'label_format') ?? LabelFormat::Gif->value;
        $labelFormat = LabelFormat::tryFrom(strtoupper($format));

        if ($labelFormat === null || $labelFormat === LabelFormat::Pdf) {
            throw InvalidConfiguration::invalid(sprintf('UPS label format must be GIF, ZPL, EPL or SPL, "%s" given.', $format));
        }

        $shipper = is_array($config['shipper'] ?? null) && Payload::string($config['shipper'], 'name') !== null ? Party::fromArray($config['shipper']) : null;
        $cache = is_array($config['cache'] ?? null) ? $config['cache'] : [];
        $versions = is_array($config['versions'] ?? null) ? array_filter($config['versions'], is_string(...)) : [];
        $int = static fn(string $key, int $default, int $min): int => is_numeric($config[$key] ?? null) ? max($min, (int) $config[$key]) : $default;
        $retry = is_array($config['retry'] ?? null) ? $config['retry'] : [];

        // The flat "retries" and "retry_delay" keys only exist in configuration files published by earlier releases.
        $attempts = is_numeric($config['retries'] ?? null) ? (int) $config['retries'] + 1 : (is_numeric($retry['attempts'] ?? null) ? (int) $retry['attempts'] : 3);
        $sleep = is_numeric($config['retry_delay'] ?? null) ? (int) $config['retry_delay'] : (is_numeric($retry['sleep'] ?? null) ? (int) $retry['sleep'] : 200);

        return new self(
            clientId: Payload::string($config, 'client_id') ?? throw InvalidConfiguration::missing('client_id', 'UPS_CLIENT_ID'),
            clientSecret: Payload::string($config, 'client_secret') ?? throw InvalidConfiguration::missing('client_secret', 'UPS_CLIENT_SECRET'),
            accountNumber: Payload::string($config, 'account_number'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            shipper: $shipper,
            units: $units,
            labelFormat: $labelFormat,
            locale: Payload::string($config, 'locale') ?? 'en_US',
            timezone: Payload::string($config, 'timezone') ?? 'UTC',
            transactionSource: Payload::string($config, 'transaction_source') ?? 'beziworld-laravel-ups',
            timeout: $int('timeout', 30, 1),
            retries: max(0, $attempts - 1),
            retryDelayMs: max(0, $sleep),
            cacheStore: Payload::string($cache, 'store'),
            cachePrefix: Payload::string($cache, 'prefix') ?? 'ups',
            versions: array_map(strval(...), $versions) + self::DEFAULT_VERSIONS,
        );
    }

    /**
     * Host of the OAuth endpoint: CIE (wwwcie.ups.com) or production (onlinetools.ups.com).
     */
    public function host(): string
    {
        return $this->sandbox ? 'https://wwwcie.ups.com' : 'https://onlinetools.ups.com';
    }

    public function apiUrl(): string
    {
        return $this->host() . '/api';
    }

    /**
     * Retry rules for requests that are safe to repeat.
     */
    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retries + 1, $this->retryDelayMs);
    }

    public function version(string $api): string
    {
        return $this->versions[$api] ?? self::DEFAULT_VERSIONS[$api] ?? 'v1';
    }

    public function requireAccountNumber(): string
    {
        return $this->accountNumber ?? throw InvalidConfiguration::missing('account_number', 'UPS_ACCOUNT_NUMBER');
    }

    public function requireShipper(): Party
    {
        return $this->shipper ?? throw InvalidConfiguration::invalid('No UPS shipper is configured: set UPS_SHIPPER_* in the environment or call shipper() on the builder.');
    }

    public function weightUnit(): string
    {
        return $this->units === self::UNITS_METRIC ? 'KGS' : 'LBS';
    }

    public function dimensionUnit(): string
    {
        return $this->units === self::UNITS_METRIC ? 'CM' : 'IN';
    }
}
