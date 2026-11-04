<?php

declare(strict_types=1);

use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Beziworld\Ups\UpsConfig;

it('reads a minimal configuration with defaults', function (): void {
    $config = UpsConfig::fromArray(['client_id' => 'id', 'client_secret' => 'secret']);

    expect($config->sandbox)->toBeFalse()
        ->and($config->host())->toBe('https://onlinetools.ups.com')
        ->and($config->apiUrl())->toBe('https://onlinetools.ups.com/api')
        ->and($config->labelFormat)->toBe(LabelFormat::Gif)
        ->and($config->weightUnit())->toBe('KGS')
        ->and($config->dimensionUnit())->toBe('CM')
        ->and($config->version('ship'))->toBe('v2409')
        ->and($config->version('locator'))->toBe('v3')
        ->and($config->shipper)->toBeNull();
});

it('uses the customer integration environment in sandbox mode', function (): void {
    $config = UpsConfig::fromArray(['client_id' => 'id', 'client_secret' => 'secret', 'sandbox' => 'true', 'units' => 'imperial']);

    expect($config->host())->toBe('https://wwwcie.ups.com')
        ->and($config->weightUnit())->toBe('LBS')
        ->and($config->dimensionUnit())->toBe('IN');
});

it('requires the OAuth client credentials', function (array $config, string $env): void {
    expect(fn() => UpsConfig::fromArray($config))->toThrow(InvalidConfiguration::class, $env);
})->with([
    'client id' => [['client_secret' => 'secret'], 'UPS_CLIENT_ID'],
    'client secret' => [['client_id' => 'id', 'client_secret' => ''], 'UPS_CLIENT_SECRET'],
]);

it('rejects unknown units and PDF as the shipping label format', function (array $options): void {
    expect(fn() => UpsConfig::fromArray(['client_id' => 'id', 'client_secret' => 'secret'] + $options))->toThrow(InvalidConfiguration::class);
})->with([
    'units' => [['units' => 'si']],
    'pdf labels' => [['label_format' => 'pdf']],
    'unknown format' => [['label_format' => 'bmp']],
]);

it('overrides API versions and reports a missing account number', function (): void {
    $config = UpsConfig::fromArray(['client_id' => 'id', 'client_secret' => 'secret', 'versions' => ['ship' => 'v2501']]);

    expect($config->version('ship'))->toBe('v2501')
        ->and($config->version('rating'))->toBe('v2409')
        ->and(fn() => $config->requireAccountNumber())->toThrow(InvalidConfiguration::class, 'UPS_ACCOUNT_NUMBER')
        ->and(fn() => $config->requireShipper())->toThrow(InvalidConfiguration::class);
});
