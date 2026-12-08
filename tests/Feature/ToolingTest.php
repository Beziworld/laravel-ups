<?php

declare(strict_types=1);

use Beziworld\Ups\Data\Parcel;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Enums\TrackingStatus;
use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Facades\Ups;
use Beziworld\Ups\Support\HttpLogger;
use Beziworld\Ups\Support\RetryPolicy;
use Beziworld\Ups\Tests\TestCase;
use Beziworld\Ups\UpsConfig;
use Beziworld\Ups\UpsManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

it('retries rate limited and failed reads up to the configured attempts', function (): void {
    config()->set('ups.retry.attempts', 2);
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response([], 502)]);

    expect(fn() => Ups::track('1Z1'))->toThrow(ApiException::class);

    Http::assertSentCount(3);
});

it('does not retry client errors', function (): void {
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response(TestCase::fixture('error'), 400)]);

    expect(fn() => Ups::track('1Z1'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('never retries a pickup or a void', function (): void {
    $this->fakeUps([TestCase::API . '/shipments/*' => Http::response([], 503)]);

    expect(fn() => Ups::voidShipment('1Z1'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('ups.retry.attempts', 1);
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response([], 500)]);

    expect(fn() => Ups::track('1Z1'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('retries token requests after a server error', function (): void {
    Http::fake([TestCase::HOST . '/security/v1/oauth/token' => Http::sequence()->push([], 503)->push(TestCase::fixture('token'))]);

    expect(Ups::accessToken())->toBe('token-1');

    Http::assertSentCount(2);
});

it('retries connection errors and wraps the last one', function (): void {
    $attempts = 0;
    $this->fakeUps([TestCase::API . '/*' => function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('timed out');
    }]);

    expect(fn() => Ups::track('1Z1'))->toThrow(ApiException::class)
        ->and($attempts)->toBe(3);
});

it('reads the retry options, including the keys of earlier releases', function (): void {
    $config = UpsConfig::fromArray(['client_id' => 'a', 'client_secret' => 'b', 'retry' => ['attempts' => 5, 'sleep' => 50]]);
    $legacy = UpsConfig::fromArray(['client_id' => 'a', 'client_secret' => 'b', 'retries' => 1, 'retry_delay' => 300]);

    expect($config->retryPolicy())->toEqual(new RetryPolicy(5, 50))
        ->and($legacy->retryPolicy())->toEqual(new RetryPolicy(2, 300))
        ->and($config->retryPolicy()->delay(3))->toBe(200);
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse()
        ->and(RetryPolicy::isTransientResponse(new Response(new GuzzleHttp\Psr7\Response(429))))->toBeTrue()
        ->and(RetryPolicy::isTransientResponse(new Response(new GuzzleHttp\Psr7\Response(429, ['Retry-After' => '10']))))->toBeFalse()
        ->and(RetryPolicy::isTransientStatus(429))->toBeTrue()
        ->and(RetryPolicy::isTransientStatus(404))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('ups.log.channel', 'ups-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->twice()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'UPS API request'
        && $context['method'] !== ''
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'client-secret'));
    Log::shouldReceive('channel')->with('ups-test')->andReturn($logger);
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response(TestCase::fixture('track'))]);

    app()->forgetInstance(UpsManager::class);
    Ups::clearResolvedInstances();

    expect(Ups::track('1Z12345E6605272234')->status)->toBe(TrackingStatus::Delivered);
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?apiKey=abc&page=2&access_token=t'))
        ->toBe('https://api.test/v1/x?apiKey=***&page=2&access_token=***')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'ups', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['u_p_s'])->toMatchArray(['environment' => 'sandbox (CIE)', 'connections' => 1, 'tracking_resolver' => 'none', 'log_channel' => 'none'])
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('client-secret');
});

it('pings the API', function (): void {
    Ups::fake();

    $this->artisan('ups:ping')->expectsOutputToContain('token issued')->assertSuccessful();
});

it('reports a failed ping', function (): void {
    Http::fake([TestCase::HOST . '/security/v1/oauth/token' => Http::response(['response' => ['errors' => [['code' => '10401', 'message' => 'ClientId is Invalid']]]], 401)]);

    $this->artisan('ups:ping')->expectsOutputToContain('ClientId is Invalid')->assertFailed();
});

it('fakes the whole shipment flow', function (): void {
    Ups::fake();

    $shipment = Ups::shipment()
        ->to(new Party('Max', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE'))
        ->parcel(new Parcel(3))
        ->reference('ORDER-7')
        ->create();

    $labels = Ups::recoverLabel($shipment->shipmentId, LabelFormat::Pdf);
    $package = Ups::track($shipment->shipmentId);
    Ups::voidShipment($shipment->shipmentId);

    expect($shipment->trackingNumbers)->toBe(['1Z12345E6605272234'])
        ->and($labels)->toHaveCount(1)
        ->and($package->status)->toBe(TrackingStatus::InTransit)
        ->and(Ups::rate(['RateRequest' => []])->serviceCode)->toBe('11');

    Ups::assertShipmentCreated(fn(array $body): bool => str_contains(json_encode($body, JSON_THROW_ON_ERROR), 'ORDER-7'));
    Ups::assertLabelRequested('1Z12345E6605272234');
    Ups::assertShipmentVoided('1Z12345E6605272234');
    Ups::assertSent(fn(Request $request): bool => $request->hasHeader('Authorization', 'Bearer fake-ups-token'));
    Ups::assertSentCount(6);
});

it('accepts response overrides', function (): void {
    Ups::fake(['/api/track/*' => TestCase::fixture('track')]);

    expect(Ups::track('1Z12345E6605272234')->isDelivered())->toBeTrue();
});

it('fakes the production host', function (): void {
    Ups::fake();
    $client = Ups::using(['client_id' => 'p', 'client_secret' => 's', 'sandbox' => false]);

    expect($client->track('1Z12345E6605272234')->trackingNumber)->toBe('1Z12345E6605272234');

    Ups::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://onlinetools.ups.com/api/track/'));
});

it('fails assertions when nothing matches', function (): void {
    Ups::fake();
    Ups::assertNothingSent();
    Ups::assertNotSent();

    expect(fn() => Ups::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Ups::assertShipmentVoided('1Z1'))->toThrow(AssertionFailedError::class)
        ->and(fn() => Ups::assertLabelRequested())->toThrow(AssertionFailedError::class)
        ->and(Ups::recorded())->toBeEmpty();
});

it('ignores requests to other services in assertions', function (): void {
    Ups::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Ups::assertNothingSent();
});
