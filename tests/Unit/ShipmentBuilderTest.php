<?php

declare(strict_types=1);

use Beziworld\Ups\Data\Customs;
use Beziworld\Ups\Data\CustomsItem;
use Beziworld\Ups\Data\Money;
use Beziworld\Ups\Data\Parcel;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Enums\Packaging;
use Beziworld\Ups\Enums\Service;
use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Beziworld\Ups\Facades\Ups;
use Carbon\CarbonImmutable;

function recipient(string $country = 'DE'): Party
{
    return new Party('Max Mustermann', 'Potsdamer Str. 1', 'Berlin', '10785', $country, phone: '030123456', email: 'max@example.com');
}

it('builds a domestic shipment request with the configured shipper and account', function (): void {
    $body = Ups::shipment()
        ->to(recipient())
        ->service(Service::Standard)
        ->parcel(new Parcel(2.25, 30.2, 20, 10, description: 'Books', reference: 'PKG-1', declaredValue: Money::of(100, 'EUR')))
        ->reference('ORDER-1')
        ->labelFormat(LabelFormat::Zpl)
        ->toArray();

    $shipment = $body['ShipmentRequest']['Shipment'];

    expect($body['ShipmentRequest']['Request']['RequestOption'])->toBe('nonvalidate')
        ->and($shipment['Shipper']['ShipperNumber'])->toBe('A1B2C3')
        ->and($shipment['Shipper']['Name'])->toBe('ACME Sp. z o.o.')
        ->and($shipment['Shipper']['AttentionName'])->toBe('Jan Nowak')
        ->and($shipment['ShipTo']['Address']['CountryCode'])->toBe('DE')
        ->and($shipment['PaymentInformation']['ShipmentCharge'])->toBe([['Type' => '01', 'BillShipper' => ['AccountNumber' => 'A1B2C3']]])
        ->and($shipment['Service'])->toBe(['Code' => '11', 'Description' => 'UPS Standard'])
        ->and($shipment['ReferenceNumber'])->toBe([['Value' => 'ORDER-1']])
        ->and($shipment['Package'][0])->toBe([
            'Description' => 'Books',
            'Packaging' => ['Code' => '02'],
            'Dimensions' => ['UnitOfMeasurement' => ['Code' => 'CM'], 'Length' => '31', 'Width' => '20', 'Height' => '10'],
            'PackageWeight' => ['UnitOfMeasurement' => ['Code' => 'KGS'], 'Weight' => '2.3'],
            'ReferenceNumber' => [['Value' => 'PKG-1']],
            'PackageServiceOptions' => ['DeclaredValue' => ['CurrencyCode' => 'EUR', 'MonetaryValue' => '100.00']],
        ])
        ->and($body['ShipmentRequest']['LabelSpecification'])->toBe([
            'LabelImageFormat' => ['Code' => 'ZPL'],
            'LabelStockSize' => ['Height' => '6', 'Width' => '4'],
        ]);
});

it('adds customs, duties, Access Point delivery, COD and service options', function (): void {
    $shipment = Ups::shipment()
        ->to(recipient('US'))
        ->service('65')
        ->parcel(new Parcel(1, packaging: Packaging::Pak))
        ->description('Cotton T-shirts')
        ->customs(new Customs(
            items: [new CustomsItem('Cotton T-shirt', 3, '12.00', '610910', 'pl', 'TS-1')],
            currency: 'usd',
            invoiceNumber: 'FV/1/2026',
            invoiceDate: CarbonImmutable::parse('2026-11-04'),
            termsOfShipment: 'DDP',
        ))
        ->paperlessDocuments(['2013-12-04-00.15.33.207814'])
        ->dutiesPaidByShipper()
        ->toAccessPoint('U12345678', new Party('ZABKA', 'Main St 1', 'New York', '10001', 'US'), holdForPickup: false)
        ->cashOnDelivery(Money::of(50, 'EUR'), '1')
        ->saturdayDelivery()
        ->negotiatedRates()
        ->shipDate(CarbonImmutable::parse('2026-11-05'))
        ->validateCity()
        ->with(['ShipmentServiceOptions' => ['DeliverToAddresseeOnlyIndicator' => '']])
        ->toArray()['ShipmentRequest']['Shipment'];

    $forms = $shipment['ShipmentServiceOptions']['InternationalForms'];

    expect($shipment['Description'])->toBe('Cotton T-shirts')
        ->and($shipment['PaymentInformation']['ShipmentCharge'][1])->toBe(['Type' => '02', 'BillShipper' => ['AccountNumber' => 'A1B2C3']])
        ->and($shipment['ShipmentIndicationType'])->toBe([['Code' => '02']])
        ->and($shipment['AlternateDeliveryAddress']['UPSAccessPointID'])->toBe('U12345678')
        ->and($shipment['ShipmentRatingOptions'])->toBe(['NegotiatedRatesIndicator' => ''])
        ->and($shipment['ShipmentDate'])->toBe('20261105')
        ->and($shipment['Package'][0]['Packaging']['Code'])->toBe('04')
        ->and($shipment['ShipmentServiceOptions']['SaturdayDeliveryIndicator'])->toBe('')
        ->and($shipment['ShipmentServiceOptions']['DeliverToAddresseeOnlyIndicator'])->toBe('')
        ->and($shipment['ShipmentServiceOptions']['COD'])->toBe(['CODFundsCode' => '1', 'CODAmount' => ['CurrencyCode' => 'EUR', 'MonetaryValue' => '50.00']])
        ->and($forms['FormType'])->toBe(['01', '07'])
        ->and($forms['InvoiceNumber'])->toBe('FV/1/2026')
        ->and($forms['InvoiceDate'])->toBe('20261104')
        ->and($forms['CurrencyCode'])->toBe('USD')
        ->and($forms['TermsOfShipment'])->toBe('DDP')
        ->and($forms['ReasonForExport'])->toBe('SALE')
        ->and($forms['Contacts']['SoldTo']['Name'])->toBe('Max Mustermann')
        ->and($forms['UserCreatedForm'])->toBe(['DocumentID' => ['2013-12-04-00.15.33.207814']])
        ->and($forms['Product'][0])->toBe([
            'Description' => ['Cotton T-shirt'],
            'Unit' => ['Number' => '3', 'UnitOfMeasurement' => ['Code' => 'PCS'], 'Value' => '12.00'],
            'CommodityCode' => '610910',
            'PartNumber' => 'TS-1',
            'OriginCountryCode' => 'PL',
        ]);
});

it('builds the rating variant with PaymentDetails and PackagingType', function (): void {
    $body = Ups::shipment()
        ->to(recipient())
        ->parcel(new Parcel(1.5, 10, 10, 10.5))
        ->billReceiver('R12345', '10785')
        ->reference('not sent when rating')
        ->toRateArray(false)['RateRequest']['Shipment'];

    expect($body)->not->toHaveKeys(['PaymentInformation', 'Service', 'ReferenceNumber'])
        ->and($body['PaymentDetails']['ShipmentCharge'][0])->toBe(['Type' => '01', 'BillReceiver' => ['AccountNumber' => 'R12345', 'Address' => ['PostalCode' => '10785']]])
        ->and($body['Shipper'])->toBe(['Name' => 'ACME Sp. z o.o.', 'AttentionName' => 'Jan Nowak', 'Address' => ['AddressLine' => ['ul. Prosta 1'], 'City' => 'Warszawa', 'PostalCode' => '00-001', 'CountryCode' => 'PL'], 'ShipperNumber' => 'A1B2C3'])
        ->and($body['Package'][0]['PackagingType'])->toBe(['Code' => '02'])
        ->and($body['Package'][0]['Dimensions']['Height'])->toBe('10.5');
});

it('rejects incomplete shipments and PDF shipping labels', function (): void {
    expect(fn() => Ups::shipment()->parcel(new Parcel(1))->toArray())->toThrow(InvalidConfiguration::class, 'recipient')
        ->and(fn() => Ups::shipment()->to(recipient())->toArray())->toThrow(InvalidConfiguration::class, 'parcels')
        ->and(fn() => Ups::shipment()->labelFormat(LabelFormat::Pdf))->toThrow(InvalidConfiguration::class, 'recoverLabel');
});

it('uses a third-party payer and an explicit shipper', function (): void {
    $shipment = Ups::shipment()
        ->shipper(new Party('Other Shop', 'Kwiatowa 2', 'Poznań', '60-001', 'PL'))
        ->shipFrom(new Party('Warehouse', 'Magazynowa 3', 'Łódź', '90-001', 'PL'))
        ->to(recipient())
        ->parcel(new Parcel(1))
        ->billThirdParty('T99999', 'de', '10115')
        ->toArray()['ShipmentRequest']['Shipment'];

    expect($shipment['Shipper']['Name'])->toBe('Other Shop')
        ->and($shipment['ShipFrom']['Name'])->toBe('Warehouse')
        ->and($shipment['PaymentInformation']['ShipmentCharge'][0]['BillThirdParty'])->toBe(['AccountNumber' => 'T99999', 'Address' => ['PostalCode' => '10115', 'CountryCode' => 'DE']]);
});
