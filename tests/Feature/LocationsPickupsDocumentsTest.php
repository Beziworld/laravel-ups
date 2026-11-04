<?php

declare(strict_types=1);

use Beziworld\Ups\Data\PaperlessDocument;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Data\PickupPiece;
use Beziworld\Ups\Data\PickupRequest;
use Beziworld\Ups\Enums\Service;
use Beziworld\Ups\Events\PickupScheduled;
use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Facades\Ups;
use Beziworld\Ups\Tests\TestCase;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

it('validates and classifies an address', function (): void {
    $this->fakeUps([TestCase::API . '/addressvalidation/v2/3*' => Http::response(TestCase::fixture('xav'))]);

    $result = Ups::validateAddress(new Party('ACME', '26601 Aliso Creek Rd', 'Aliso Viejo', '92656', 'us', stateCode: 'CA'), maxCandidates: 5);

    expect($result->valid)->toBeTrue()
        ->and($result->ambiguous)->toBeFalse()
        ->and($result->isResidential())->toBeTrue()
        ->and($result->bestCandidate()?->postalCodeExtension)->toBe('4000')
        ->and($result->bestCandidate()?->addressLines)->toBe(['26601 ALISO CREEK RD']);

    Http::assertSent(fn(Request $request): bool => $request->url() === TestCase::API . '/addressvalidation/v2/3?maximumcandidatelistsize=5'
        && ($request->data()['XAVRequest']['AddressKeyFormat']['PoliticalDivision1'] ?? null) === 'CA'
        && ($request->data()['XAVRequest']['AddressKeyFormat']['CountryCode'] ?? null) === 'US');
});

it('finds Access Points near an address', function (): void {
    $this->fakeUps([TestCase::API . '/locations/v3/search/availabilities/64*' => Http::response(TestCase::fixture('locator'))]);

    $points = Ups::accessPoints(new Party('x', 'Marszałkowska 1', 'Warszawa', '00-001', 'PL'), limit: 5, radius: 10);

    expect($points)->toHaveCount(1)
        ->and($points[0]->id)->toBe('U12345678')
        ->and($points[0]->name)->toBe('ZABKA')
        ->and($points[0]->latitude)->toBe(52.231)
        ->and($points[0]->distance)->toBe(0.4)
        ->and($points[0]->distanceUnit)->toBe('KM')
        ->and($points[0]->phones)->toBe(['48221234567'])
        ->and($points[0]->toParty()->city)->toBe('WARSZAWA');

    Http::assertSent(fn(Request $request): bool => ($request->data()['LocatorRequest']['LocationSearchCriteria'] ?? null) === [
        'MaximumListSize' => '5',
        'SearchRadius' => '10',
        'AccessPointSearch' => ['AccessPointStatus' => '01'],
    ] && ($request->data()['LocatorRequest']['UnitOfMeasurement']['Code'] ?? null) === 'KM');
});

it('looks up an Access Point by coordinates and by id', function (): void {
    $this->fakeUps([TestCase::API . '/locations/v3/search/availabilities/64*' => Http::response(TestCase::fixture('locator'))]);

    expect(Ups::accessPointsNear(52.23, 21.01, 'pl'))->toHaveCount(1)
        ->and(Ups::accessPoint('U12345678', 'PL')?->locationId)->toBe('393071');

    Http::assertSent(fn(Request $request): bool => ($request->data()['LocatorRequest']['OriginAddress']['Geocode'] ?? null) === ['Latitude' => '52.23', 'Longitude' => '21.01']);
    Http::assertSent(fn(Request $request): bool => ($request->data()['LocatorRequest']['LocationSearchCriteria']['AccessPointSearch']['PublicAccessPointID'] ?? null) === 'U12345678');
});

it('raises the Locator error returned in the document', function (): void {
    $this->fakeUps([TestCase::API . '/locations/*' => Http::response(['LocatorResponse' => ['Response' => ['ResponseStatusCode' => '0', 'Error' => ['ErrorSeverity' => 'Hard', 'ErrorCode' => '350104', 'ErrorDescription' => 'No locations found']]]])]);

    expect(fn() => Ups::accessPointsNear(0, 0, 'PL'))->toThrow(ApiException::class, '350104');
});

it('schedules a pickup at the shipper address and cancels it', function (): void {
    Event::fake([PickupScheduled::class]);
    $this->fakeUps([
        TestCase::API . '/pickupcreation/v2409/pickup' => Http::response(TestCase::fixture('pickup')),
        TestCase::API . '/shipments/v2409/pickup/02' => Http::response(['PickupCancelResponse' => ['Response' => ['ResponseStatus' => ['Code' => '1']], 'PickupType' => '01']]),
    ]);

    $confirmation = Ups::schedulePickup(new PickupRequest(
        date: CarbonImmutable::parse('2026-11-05'),
        readyTime: '09:00',
        closeTime: '17:00',
        pieces: [new PickupPiece(Service::Standard, 2, 'DE')],
        totalWeight: 3.0,
        rate: true,
        trackingNumbers: ['1Z12345E6605272234'],
    ));
    Ups::cancelPickup($confirmation->prn);

    expect($confirmation->prn)->toBe('2929602E9CP')
        ->and($confirmation->rateStatus)->toBe('01')
        ->and($confirmation->totalCharge?->amount)->toBe('12.50');

    Http::assertSent(function (Request $request): bool {
        $body = $request->data()['PickupCreationRequest'] ?? null;

        return is_array($body)
            && $body['PickupDateInfo'] === ['CloseTime' => '1700', 'ReadyTime' => '0900', 'PickupDate' => '20261105']
            && $body['Shipper'] === ['Account' => ['AccountNumber' => 'A1B2C3', 'AccountCountryCode' => 'PL']]
            && $body['PickupPiece'] === [['ServiceCode' => '011', 'Quantity' => '2', 'DestinationCountryCode' => 'DE', 'ContainerCode' => '01']]
            && $body['PickupAddress']['Phone'] === ['Number' => '+48 500 600 700']
            && $body['AlternateAddressIndicator'] === 'N'
            && $body['RatePickupIndicator'] === 'Y'
            && $body['TrackingData'] === [['TrackingNumber' => '1Z12345E6605272234']]
            && $body['PaymentMethod'] === '01';
    });
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && $request->hasHeader('Prn', '2929602E9CP'));
    Event::assertDispatched(PickupScheduled::class);
});

it('uploads, attaches and deletes paperless documents', function (): void {
    $this->fakeUps([
        TestCase::API . '/paperlessdocuments/v2/upload' => Http::response(['UploadResponse' => ['Response' => ['ResponseStatus' => ['Code' => '1']], 'FormsHistoryDocumentID' => ['DocumentID' => ['2026-11-04-10.00.00.000001']]]]),
        TestCase::API . '/paperlessdocuments/v2/image' => Http::response(['PushToImageRepositoryResponse' => ['Response' => ['ResponseStatus' => ['Code' => '1']], 'FormsGroupID' => 'FG123']]),
        TestCase::API . '/paperlessdocuments/v2/DocumentId/ShipperNumber' => Http::response(['DeleteResponse' => ['Response' => ['ResponseStatus' => ['Code' => '1']]]]),
    ]);

    $ids = Ups::uploadDocuments([new PaperlessDocument('invoice.pdf', '%PDF-1.7')]);
    $group = Ups::attachDocuments($ids, '1Z12345E6605272234', CarbonImmutable::parse('2026-11-04 10:15:30'));
    Ups::deleteDocument($ids[0]);

    expect($ids)->toBe(['2026-11-04-10.00.00.000001'])->and($group)->toBe('FG123');

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/upload')
        && $request->hasHeader('ShipperNumber', 'A1B2C3')
        && ($request->data()['UploadRequest']['UserCreatedForm'][0] ?? null) === [
            'UserCreatedFormFileName' => 'invoice.pdf',
            'UserCreatedFormFile' => base64_encode('%PDF-1.7'),
            'UserCreatedFormFileFormat' => 'pdf',
            'UserCreatedFormDocumentType' => '002',
        ]);
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/image')
        && ($request->data()['PushToImageRepositoryRequest']['ShipmentDateAndTime'] ?? null) === '2026-11-04-10.15.30'
        && ($request->data()['PushToImageRepositoryRequest']['TrackingNumber'] ?? null) === ['1Z12345E6605272234']);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && $request->hasHeader('DocumentId', '2026-11-04-10.00.00.000001'));
});
