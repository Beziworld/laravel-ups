<?php

declare(strict_types=1);

use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Beziworld\Ups\Facades\Ups;
use Beziworld\Ups\Tests\TestCase;
use Beziworld\Ups\UpsClient;
use Beziworld\Ups\UpsConfig;
use Beziworld\Ups\UpsManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('resolves the default client and configuration from the container', function (): void {
    expect(app(UpsClient::class)->config()->accountNumber)->toBe('A1B2C3')
        ->and(app(UpsConfig::class)->sandbox)->toBeTrue()
        ->and(Ups::connection())->toBe(Ups::connection('default'))
        ->and(Ups::connectionNames())->toBe(['default']);
});

it('uses named connections with shared options', function (): void {
    config()->set('ups.connections.eu', ['client_id' => 'eu-id', 'client_secret' => 'eu-secret', 'account_number' => 'EU0001', 'sandbox' => true]);
    config()->set('ups.units', 'imperial');
    $this->fakeUps();

    $client = Ups::connection('eu');
    $client->accessToken();

    expect($client->connectionName())->toBe('eu')
        ->and($client->config()->weightUnit())->toBe('LBS');

    Http::assertSent(fn(Request $request): bool => $request->hasHeader('Authorization', 'Basic ' . base64_encode('eu-id:eu-secret')) && $request->hasHeader('x-merchant-id', 'EU0001'));
});

it('creates clients for runtime credentials', function (): void {
    $client = Ups::using(['client_id' => 'tenant', 'client_secret' => 'secret', 'account_number' => 'T00001']);

    expect($client->config()->clientId)->toBe('tenant')
        ->and($client->config()->sandbox)->toBeFalse()
        ->and($client->config()->host())->toBe('https://onlinetools.ups.com')
        ->and($client->config()->shipper)->toBeNull();
});

it('rejects unknown connections and missing methods', function (): void {
    expect(fn() => Ups::connection('missing'))->toThrow(InvalidConfiguration::class, 'missing')
        ->and(fn() => app(UpsManager::class)->doesNotExist())->toThrow(BadMethodCallException::class);
});

it('checks the credentials with an artisan command', function (): void {
    $this->fakeUps();

    $this->artisan('ups:check')->expectsOutputToContain('token issued by https://wwwcie.ups.com')->assertSuccessful();
});

it('fails the check command when UPS rejects the credentials', function (): void {
    Http::fake([TestCase::HOST . '/security/v1/oauth/token' => Http::response(['response' => ['errors' => [['code' => '10401', 'message' => 'ClientId is Invalid']]]], 401)]);

    $this->artisan('ups:check', ['connection' => 'default'])->expectsOutputToContain('ClientId is Invalid')->assertFailed();
});
