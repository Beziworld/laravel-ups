<?php

declare(strict_types=1);

use Beziworld\Ups\Data\Parcel;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Events\ShipmentCreated;
use Beziworld\Ups\Events\ShipmentVoided;
use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Facades\Ups;
use Beziworld\Ups\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

function shipmentBuilder(): Beziworld\Ups\Shipments\ShipmentBuilder
{
    return Ups::shipment()
        ->to(new Party('Max Mustermann', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE'))
        ->parcel(new Parcel(1.5))
        ->parcel(new Parcel(1.5));
}

it('creates a shipment and decodes its labels and invoice', function (): void {
    Event::fake([ShipmentCreated::class]);
    $this->fakeUps([TestCase::API . '/shipments/v2409/ship' => Http::response(TestCase::fixture('ship'))]);

    $result = shipmentBuilder()->customerContext('ORDER-1')->create();

    expect($result->shipmentId)->toBe('1Z12345E6605272234')
        ->and($result->trackingNumbers)->toBe(['1Z12345E6605272234', '1Z12345E6605272243'])
        ->and($result->labels)->toHaveCount(2)
        ->and($result->label()?->content)->toBe('GIF89a-label')
        ->and($result->label()?->html)->toBe('<html>label</html>')
        ->and($result->label('1Z12345E6605272243')?->html)->toBeNull()
        ->and($result->documents[0]->content)->toBe('%PDF-1.7 invoice')
        ->and($result->documents[0]->formGroupId)->toBe('8D7A2B5E9C2D41F1A9C0')
        ->and($result->totalCharges?->amount)->toBe('41.20')
        ->and($result->negotiatedCharges?->amount)->toBe('30.15')
        ->and($result->billingWeight)->toBe('3.0 KGS')
        ->and($result->alerts)->toBe(['129001 Additional Handling has automatically been set on Package 1.']);

    Http::assertSent(fn(Request $request): bool => $request->url() === TestCase::API . '/shipments/v2409/ship'
        && $request->method() === 'POST'
        && ($request->data()['ShipmentRequest']['Request']['TransactionReference']['CustomerContext'] ?? null) === 'ORDER-1'
        && count($request->data()['ShipmentRequest']['Shipment']['Package'] ?? []) === 2);

    Event::assertDispatched(ShipmentCreated::class, fn(ShipmentCreated $event): bool => $event->connection === 'default' && $event->shipment->shipmentId === '1Z12345E6605272234');
});

it('never retries a shipment after a server error', function (): void {
    $this->fakeUps([TestCase::API . '/shipments/v2409/ship' => Http::response(['response' => ['errors' => [['code' => '190001', 'message' => 'The Shipping system is unavailable']]]], 503)]);

    expect(fn() => shipmentBuilder()->create())->toThrow(ApiException::class, '190001');

    Http::assertSentCount(2);
});

it('exposes the UPS error code of a rejected shipment', function (): void {
    $this->fakeUps([TestCase::API . '/shipments/v2409/ship' => Http::response(TestCase::fixture('error'), 400)]);

    try {
        shipmentBuilder()->create();
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->httpStatus())->toBe(400)
            ->and($exception->errorCode())->toBe('120100')
            ->and($exception->errors()[0]['message'])->toBe('Missing or invalid shipper number')
            ->and($exception->isRateLimited())->toBeFalse();
    }
});

it('voids selected packages of a shipment', function (): void {
    Event::fake([ShipmentVoided::class]);
    $this->fakeUps([TestCase::API . '/shipments/v2409/void/cancel/*' => Http::response(TestCase::fixture('void'))]);

    $result = Ups::voidShipment('1Z12345E6605272234', ['1Z12345E6605272234', '1Z12345E6605272243']);

    expect($result->voided)->toBeTrue()
        ->and($result->status)->toBe('Voided')
        ->and($result->packages)->toBe(['1Z12345E6605272234' => true]);

    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE'
        && str_starts_with($request->url(), TestCase::API . '/shipments/v2409/void/cancel/1Z12345E6605272234?trackingnumber=')
        && urldecode(parse_url($request->url(), PHP_URL_QUERY) ?: '') === 'trackingnumber=["1Z12345E6605272234","1Z12345E6605272243"]');
    Event::assertDispatched(ShipmentVoided::class);
});

it('recovers a label as PDF and as ZPL with the stock size', function (): void {
    $this->fakeUps([TestCase::API . '/labels/v1/recovery' => Http::response(TestCase::fixture('label-recovery'))]);

    $labels = Ups::recoverLabel('1Z12345E6605272234', LabelFormat::Zpl);

    expect($labels)->toHaveCount(1)
        ->and($labels[0]->format)->toBe('ZPL')
        ->and($labels[0]->content)->toBe('^XA^FDlabel^FS^XZ');

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/labels/v1/recovery')
        && ($request->data()['LabelRecoveryRequest']['TrackingNumber'] ?? null) === '1Z12345E6605272234'
        && ($request->data()['LabelRecoveryRequest']['LabelSpecification']['LabelStockSize'] ?? null) === ['Height' => '6', 'Width' => '4']);
});
