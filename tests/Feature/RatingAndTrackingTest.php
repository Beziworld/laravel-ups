<?php

declare(strict_types=1);

use Beziworld\Ups\Data\Parcel;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Enums\Service;
use Beziworld\Ups\Enums\TrackingStatus;
use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Facades\Ups;
use Beziworld\Ups\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('shops every service sorted by price', function (): void {
    $this->fakeUps([TestCase::API . '/rating/v2409/Shop' => Http::response(TestCase::fixture('shop'))]);

    $rates = Ups::shipment()
        ->to(new Party('Max', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE'))
        ->parcel(new Parcel(3))
        ->negotiatedRates()
        ->shop();

    expect($rates)->toHaveCount(2)
        ->and($rates[0]->serviceCode)->toBe('11')
        ->and($rates[0]->service())->toBe(Service::Standard)
        ->and($rates[0]->price()->amount)->toBe('30.15')
        ->and($rates[0]->total->amount)->toBe('41.20')
        ->and($rates[1]->serviceName)->toBe('UPS Worldwide Express')
        ->and($rates[1]->businessDaysInTransit)->toBe(1)
        ->and($rates[1]->deliveryByTime)->toBe('12:00 P.M.')
        ->and($rates[1]->alerts)->toBe(['110971 Your invoice may vary from the displayed reference rates']);

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/rating/v2409/Shop')
        && ! isset($request->data()['RateRequest']['Shipment']['Service'])
        && ($request->data()['RateRequest']['Shipment']['ShipmentRatingOptions'] ?? null) === ['NegotiatedRatesIndicator' => '']);
});

it('rates the selected service', function (): void {
    $this->fakeUps([TestCase::API . '/rating/v2409/Rate' => Http::response(TestCase::fixture('shop'))]);

    $rate = Ups::shipment()->to(new Party('Max', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE'))->parcel(new Parcel(3))->service(Service::WorldwideExpress)->rate();

    expect($rate->serviceCode)->toBe('07');

    Http::assertSent(fn(Request $request): bool => ($request->data()['RateRequest']['Shipment']['Service']['Code'] ?? null) === '07');
});

it('retries read-only calls after a server error', function (): void {
    $this->fakeUps([TestCase::API . '/rating/v2409/Rate' => Http::sequence()->push([], 503)->push(TestCase::fixture('shop'))]);

    expect(Ups::rate(['RateRequest' => []])->serviceCode)->toBe('07');

    Http::assertSentCount(3);
});

it('tracks a package with typed events', function (): void {
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response(TestCase::fixture('track'))]);

    $package = Ups::track('1Z12345E6605272234', withMilestones: true);

    expect($package->status)->toBe(TrackingStatus::Delivered)
        ->and($package->isDelivered())->toBeTrue()
        ->and($package->statusDescription)->toBe('Delivered')
        ->and($package->serviceName)->toBe('UPS Standard')
        ->and($package->receivedBy)->toBe('KOWALSKA')
        ->and($package->deliveredAt?->format('Y-m-d H:i'))->toBe('2026-11-03 14:30')
        ->and($package->events)->toHaveCount(3)
        ->and($package->latestEvent()?->isDelivered())->toBeTrue()
        ->and($package->latestEvent()?->city)->toBe('Warszawa')
        ->and($package->events[1]->occurredAt?->utc()->format('Y-m-d H:i'))->toBe('2026-11-02 07:15')
        ->and($package->events[2]->status())->toBe(TrackingStatus::LabelCreated)
        ->and($package->events[2]->countryCode)->toBe('PL');

    Http::assertSent(fn(Request $request): bool => $request->method() === 'GET'
        && str_contains($request->url(), '/track/v1/details/1Z12345E6605272234?locale=en_US')
        && str_contains($request->url(), 'returnMilestones=true'));
});

it('reports an unknown tracking number as not found', function (): void {
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response(['response' => ['errors' => [['code' => 'TV1002', 'message' => 'Tracking number information not found']]]], 404)]);

    try {
        Ups::track('1Z0000000000000000');
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->isNotFound())->toBeTrue()->and($exception->errorCode())->toBe('TV1002');
    }
});

it('tracks by reference number within a date range', function (): void {
    $this->fakeUps([TestCase::API . '/track/v1/reference/details/*' => Http::response(TestCase::fixture('track'))]);

    $packages = Ups::trackByReference('ORDER-1', CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-04'), 'PL');

    expect($packages)->toHaveCount(1);

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), '/track/v1/reference/details/ORDER-1?')
        && str_contains($request->url(), 'fromPickUpDate=20261101')
        && str_contains($request->url(), 'toPickUpDate=20261104')
        && str_contains($request->url(), 'destCountry=PL')
        && str_contains($request->url(), 'shipperNumber=A1B2C3'));
});

it('passes the Retry-After value of a rate limited call', function (): void {
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response(['response' => ['errors' => [['code' => '429', 'message' => 'Rate Limit Exceeded']]]], 429, ['Retry-After' => '12'])]);

    try {
        Ups::track('1Z12345E6605272234');
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->isRateLimited())->toBeTrue()->and($exception->retryAfter())->toBe(12);
    }

    Http::assertSentCount(2);
});
