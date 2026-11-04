<?php

declare(strict_types=1);

use Beziworld\Ups\Data\Customs;
use Beziworld\Ups\Data\CustomsItem;
use Beziworld\Ups\Data\Label;
use Beziworld\Ups\Data\Money;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Data\PickupPiece;
use Beziworld\Ups\Data\TrackingEvent;
use Beziworld\Ups\Enums\Service;
use Beziworld\Ups\Enums\TrackingStatus;
use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Beziworld\Ups\Support\Payload;

it('normalises money to two decimals and an upper-case currency', function (): void {
    expect(Money::of(12.5, 'eur'))->amount->toBe('12.50')->currency->toBe('EUR')
        ->and(Money::fromUps(['CurrencyCode' => 'USD', 'MonetaryValue' => '7.1']))->amount->toBe('7.10')
        ->and(Money::fromUps(['CurrencyCode' => 'USD']))->toBeNull()
        ->and((string) Money::of('3', 'PLN'))->toBe('3.00 PLN');
});

it('maps a party to the UPS address container', function (): void {
    $party = new Party('Anna Kowalska', ['Długa 5', 'm. 3', ''], 'Kraków', '30-001', 'pl', phone: '+48 600-700-800', residential: true);

    expect($party->toUps(true))->toBe([
        'Name' => 'Anna Kowalska',
        'AttentionName' => 'Anna Kowalska',
        'Phone' => ['Number' => '48600700800'],
        'Address' => [
            'AddressLine' => ['Długa 5', 'm. 3'],
            'City' => 'Kraków',
            'PostalCode' => '30-001',
            'CountryCode' => 'PL',
            'ResidentialAddressIndicator' => '',
        ],
    ]);
});

it('builds a party from configuration and reports missing keys', function (): void {
    $party = Party::fromArray(['name' => 'ACME', 'address' => 'Prosta 1', 'city' => 'Warszawa', 'postal_code' => '00-001', 'country_code' => 'pl']);

    expect($party->countryCode)->toBe('PL')
        ->and($party->addressLines)->toBe(['Prosta 1'])
        ->and(fn() => Party::fromArray(['name' => 'ACME']))->toThrow(InvalidConfiguration::class);
});

it('sums customs lines', function (): void {
    $customs = new Customs([new CustomsItem('T-shirt', 3, '10.50'), new CustomsItem('Cap', 1, '4')], 'eur');

    expect($customs->total())->amount->toBe('35.50')->currency->toBe('EUR');
});

it('pads pickup service codes to three digits', function (): void {
    expect((new PickupPiece(Service::Standard, 2, 'DE'))->serviceCode())->toBe('011')
        ->and((new PickupPiece('65', 1, 'US'))->serviceCode())->toBe('065');
});

it('decodes labels and rejects invalid base64', function (): void {
    $label = Label::fromUps('1Z1', ['ImageFormat' => ['Code' => 'zpl'], 'GraphicImage' => base64_encode('^XA^XZ')]);

    expect($label->content)->toBe('^XA^XZ')
        ->and($label->format)->toBe('ZPL')
        ->and($label->extension())->toBe('zpl')
        ->and($label->mimeType())->toBe('text/plain')
        ->and($label->base64())->toBe(base64_encode('^XA^XZ'))
        ->and(fn() => Label::fromUps('1Z1', ['GraphicImage' => '%%%']))->toThrow(ApiException::class)
        ->and(fn() => Label::fromUps('1Z1', []))->toThrow(ApiException::class);
});

it('maps UPS status letters to tracking statuses', function (?string $type, TrackingStatus $status): void {
    expect(TrackingStatus::fromType($type))->toBe($status);
})->with([
    ['D', TrackingStatus::Delivered],
    ['i', TrackingStatus::InTransit],
    ['X', TrackingStatus::Exception],
    ['P', TrackingStatus::PickedUp],
    ['M', TrackingStatus::LabelCreated],
    ['RS', TrackingStatus::Unknown],
    [null, TrackingStatus::Unknown],
]);

it('parses scan times with the UPS offset', function (): void {
    $event = TrackingEvent::fromArray(['date' => '20261102', 'time' => '81500', 'gmtOffset' => '+01:00', 'status' => ['type' => 'I']]);

    expect($event->occurredAt?->format('Y-m-d H:i:s P'))->toBe('2026-11-02 08:15:00 +01:00')
        ->and(TrackingEvent::parseTime('2026-11-02', '1200', 'UTC'))->toBeNull();
});

it('normalises single objects and lists of UPS containers', function (): void {
    expect(Payload::items(['a' => ['x' => 1]], 'a'))->toBe([['x' => 1]])
        ->and(Payload::items(['a' => [['x' => 1], ['x' => 2]]], 'a'))->toHaveCount(2)
        ->and(Payload::items(['a' => ''], 'a'))->toBe([])
        ->and(Payload::has(['b' => ['Indicator' => '']], 'b.Indicator'))->toBeTrue()
        ->and(Payload::number(2.50))->toBe('2.5')
        ->and(Payload::number(3.0))->toBe('3')
        ->and(Payload::clean(['a' => null, 'b' => '', 'c' => [], 'd' => ['e' => null]]))->toBe(['b' => '']);
});
