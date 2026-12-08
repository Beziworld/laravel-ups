<?php

declare(strict_types=1);

use Beziworld\Ups\Events\ShipmentStatusChanged;
use Beziworld\Ups\Tests\TestCase;
use Beziworld\Ups\Tracking\TrackingPoller;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/**
 * Builds a Track API response with one package in the given status.
 *
 * @return array<string, mixed>
 */
function upsTrackResponse(string $number, string $type, string $code): array
{
    return ['trackResponse' => ['shipment' => [['package' => [[
        'trackingNumber' => $number,
        'activity' => [['status' => ['type' => $type, 'description' => 'Status ' . $code, 'code' => 'XX', 'statusCode' => $code], 'date' => '20261102', 'time' => '081500']],
        'currentStatus' => ['code' => $code, 'description' => 'Status ' . $code, 'type' => $type],
    ]]]]]];
}

final class UpsUndeliveredPackages
{
    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return ['1ZAAA', '1ZBBB'];
    }
}

beforeEach(function (): void {
    config()->set('ups.retry.attempts', 1);
});

it('dispatches an event on the first sighting and on every change only', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::sequence()
        ->push(upsTrackResponse('1ZAAA', 'I', '005'))
        ->push(upsTrackResponse('1ZAAA', 'I', '005'))
        ->push(upsTrackResponse('1ZAAA', 'D', '011'))]);

    $this->artisan('ups:track', ['numbers' => ['1ZAAA']])->expectsOutputToContain('1 status change(s) dispatched')->assertSuccessful();
    $this->artisan('ups:track', ['numbers' => ['1ZAAA']])->expectsOutputToContain('0 status change(s) dispatched')->assertSuccessful();
    $this->artisan('ups:track', ['numbers' => ['1ZAAA']])->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->trackingNumber === '1ZAAA'
        && $event->previousStatus === null && $event->status === '005' && $event->event->statusCode === '005' && $event->connection === 'default');
    Event::assertDispatched(ShipmentStatusChanged::class, fn(ShipmentStatusChanged $event): bool => $event->previousStatus === '005'
        && $event->status === '011' && $event->package->isDelivered());

    expect(app(TrackingPoller::class)->lastStatus('1ZAAA'))->toBe('011');
});

it('tracks the numbers returned by the resolver', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    config()->set('ups.tracking.resolver', UpsUndeliveredPackages::class);
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => fn(Request $request) => Http::response(upsTrackResponse(
        str_contains($request->url(), '1ZAAA') ? '1ZAAA' : '1ZBBB',
        'I',
        '005',
    ))]);

    $this->artisan('ups:track')->expectsOutputToContain('2 package(s) checked, 2 status change(s)')->assertSuccessful();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 2);
});

it('reports failed numbers without stopping the others', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    $this->fakeUps([
        TestCase::API . '/track/v1/details/1ZBAD*' => Http::response(TestCase::fixture('error'), 400),
        TestCase::API . '/track/v1/details/*' => Http::response(upsTrackResponse('1ZAAA', 'I', '005')),
    ]);

    $this->artisan('ups:track', ['numbers' => ['1ZBAD', '1ZAAA']])
        ->expectsOutputToContain('1ZBAD')
        ->expectsOutputToContain('1 failed')
        ->assertFailed();

    Event::assertDispatchedTimes(ShipmentStatusChanged::class, 1);
});

it('dispatches the event again when a listener failed', function (): void {
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response(upsTrackResponse('1ZAAA', 'I', '005'))]);
    $calls = 0;
    Event::listen(ShipmentStatusChanged::class, function () use (&$calls): void {
        if (++$calls === 1) {
            throw new RuntimeException('listener failed');
        }
    });

    $first = app(TrackingPoller::class)->poll(['1ZAAA']);
    $second = app(TrackingPoller::class)->poll(['1ZAAA', ' ', '1ZAAA']);

    expect($first->failures)->toBe(['1ZAAA' => 'listener failed'])
        ->and($second->changed)->toBe(['1ZAAA'])
        ->and($second->checked)->toBe(1)
        ->and($calls)->toBe(2);

    app(TrackingPoller::class)->forget('1ZAAA');

    expect(app(TrackingPoller::class)->lastStatus('1ZAAA'))->toBeNull();
});

it('skips packages without events', function (): void {
    Event::fake([ShipmentStatusChanged::class]);
    $this->fakeUps([TestCase::API . '/track/v1/details/*' => Http::response(['trackResponse' => ['shipment' => [['package' => [['trackingNumber' => '1ZAAA']]]]]])]);

    expect(app(TrackingPoller::class)->poll(['1ZAAA'])->changed)->toBe([]);

    Event::assertNotDispatched(ShipmentStatusChanged::class);
});

it('fails without numbers and without a resolver', function (): void {
    $this->artisan('ups:track')->expectsOutputToContain('no tracking resolver configured')->assertFailed();
});

it('rejects a resolver that is not invokable', function (): void {
    config()->set('ups.tracking.resolver', stdClass::class);

    $this->artisan('ups:track')->expectsOutputToContain('must be invokable')->assertFailed();
});
