<?php

declare(strict_types=1);

namespace Beziworld\Ups\Shipments;

use Beziworld\Ups\Data\Customs;
use Beziworld\Ups\Data\Money;
use Beziworld\Ups\Data\Parcel;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Data\Rate;
use Beziworld\Ups\Data\ShipmentResult;
use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Enums\Service;
use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Beziworld\Ups\Support\Payload;
use Beziworld\Ups\UpsClient;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Fluent builder of a UPS shipment, used both to create the shipment and to rate it.
 *
 * Units follow the connection configuration: kilograms and centimetres for
 * "metric", pounds and inches for "imperial". The shipper defaults to the
 * address configured for the connection and pays with its account number.
 */
final class ShipmentBuilder
{
    private ?Party $shipper = null;

    private ?Party $shipFrom = null;

    private ?Party $recipient = null;

    private string $service = '11';

    /** @var list<Parcel> */
    private array $parcels = [];

    private ?string $description = null;

    /** @var list<string> */
    private array $references = [];

    private ?LabelFormat $labelFormat = null;

    private int $labelHeight = 6;

    private bool $saturdayDelivery = false;

    private ?Money $codAmount = null;

    private ?string $codFundsCode = null;

    private ?string $accessPointId = null;

    private ?Party $accessPointAddress = null;

    private string $accessPointIndication = '01';

    private ?Customs $customs = null;

    /** @var list<string> */
    private array $paperlessDocumentIds = [];

    /** @var array<string, mixed>|null */
    private ?array $transportationPayer = null;

    /** @var array<string, mixed>|null */
    private ?array $dutiesPayer = null;

    private bool $negotiatedRates = false;

    private ?DateTimeInterface $shipDate = null;

    private bool $validateCity = false;

    private ?string $customerContext = null;

    private ?Money $invoiceLineTotal = null;

    private bool $documentsOnly = false;

    /** @var array<string, mixed> */
    private array $extra = [];

    public function __construct(private readonly UpsClient $client) {}

    /**
     * Shipper and owner of the paying account; defaults to the configured shipper.
     */
    public function shipper(Party $shipper): self
    {
        $this->shipper = $shipper;

        return $this;
    }

    /**
     * Pickup address when it differs from the shipper address.
     */
    public function shipFrom(Party $shipFrom): self
    {
        $this->shipFrom = $shipFrom;

        return $this;
    }

    public function to(Party $recipient): self
    {
        $this->recipient = $recipient;

        return $this;
    }

    public function service(Service|string $service): self
    {
        $this->service = $service instanceof Service ? $service->value : $service;

        return $this;
    }

    public function parcel(Parcel $parcel): self
    {
        $this->parcels[] = $parcel;

        return $this;
    }

    /**
     * @param list<Parcel> $parcels
     */
    public function parcels(array $parcels): self
    {
        $this->parcels = $parcels;

        return $this;
    }

    /**
     * Description of goods (up to 50 characters); required for international shipments.
     */
    public function description(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Shipment reference printed on the label (up to 35 characters).
     */
    public function reference(string $reference): self
    {
        $this->references[] = $reference;

        return $this;
    }

    /**
     * Label format; thermal formats use a 4x6 or 4x8 inch stock.
     */
    public function labelFormat(LabelFormat $format, int $heightInches = 6): self
    {
        if ($format === LabelFormat::Pdf) {
            throw InvalidConfiguration::invalid('The UPS Shipping API does not issue PDF labels; create the shipment with GIF or a thermal format and use UpsClient::recoverLabel() for a PDF.');
        }

        $this->labelFormat = $format;
        $this->labelHeight = $heightInches === 8 ? 8 : 6;

        return $this;
    }

    public function saturdayDelivery(bool $enabled = true): self
    {
        $this->saturdayDelivery = $enabled;

        return $this;
    }

    /**
     * Cash on delivery (shipment level, EU origin).
     *
     * @param string $fundsCode CODFundsCode from the UPS "COD Supported Countries" appendix for the origin country.
     */
    public function cashOnDelivery(Money $amount, string $fundsCode): self
    {
        $this->codAmount = $amount;
        $this->codFundsCode = $fundsCode;

        return $this;
    }

    /**
     * Delivers to a UPS Access Point.
     *
     * @param bool $holdForPickup true: "Hold for Pickup at UPS Access Point" (01); false: "UPS Access Point Delivery" (02).
     */
    public function toAccessPoint(string $accessPointId, Party $location, bool $holdForPickup = true): self
    {
        $this->accessPointId = $accessPointId;
        $this->accessPointAddress = $location;
        $this->accessPointIndication = $holdForPickup ? '01' : '02';

        return $this;
    }

    /**
     * Commercial invoice generated by UPS for an international shipment.
     */
    public function customs(Customs $customs): self
    {
        $this->customs = $customs;

        return $this;
    }

    /**
     * Attaches documents uploaded with UpsClient::uploadDocuments() (paperless invoice, form type 07).
     *
     * @param list<string> $documentIds
     */
    public function paperlessDocuments(array $documentIds): self
    {
        $this->paperlessDocumentIds = $documentIds;

        return $this;
    }

    public function documentsOnly(bool $enabled = true): self
    {
        $this->documentsOnly = $enabled;

        return $this;
    }

    /**
     * Bills transportation to the recipient's UPS account.
     */
    public function billReceiver(string $accountNumber, ?string $postalCode = null): self
    {
        $this->transportationPayer = ['BillReceiver' => Payload::clean(['AccountNumber' => $accountNumber, 'Address' => ['PostalCode' => $postalCode]])];

        return $this;
    }

    /**
     * Bills transportation to a third-party UPS account.
     */
    public function billThirdParty(string $accountNumber, string $countryCode, ?string $postalCode = null): self
    {
        $this->transportationPayer = ['BillThirdParty' => Payload::clean(['AccountNumber' => $accountNumber, 'Address' => ['PostalCode' => $postalCode, 'CountryCode' => strtoupper($countryCode)]])];

        return $this;
    }

    /**
     * Shipper pays duties and taxes (delivered duty paid); otherwise the recipient pays them.
     */
    public function dutiesPaidByShipper(?string $accountNumber = null): self
    {
        $this->dutiesPayer = ['BillShipper' => ['AccountNumber' => $accountNumber ?? $this->client->config()->requireAccountNumber()]];

        return $this;
    }

    /**
     * Requests the account (negotiated) rates in addition to the published ones.
     */
    public function negotiatedRates(bool $enabled = true): self
    {
        $this->negotiatedRates = $enabled;

        return $this;
    }

    /**
     * Future ship date (up to 7 days ahead).
     */
    public function shipDate(DateTimeInterface $date): self
    {
        $this->shipDate = $date;

        return $this;
    }

    /**
     * Asks UPS to validate the recipient city and postal code (RequestOption "validate").
     */
    public function validateCity(bool $enabled = true): self
    {
        $this->validateCity = $enabled;

        return $this;
    }

    /**
     * Value echoed back by UPS in the response (up to 512 characters).
     */
    public function customerContext(string $context): self
    {
        $this->customerContext = $context;

        return $this;
    }

    /**
     * Invoice line total, required for forward shipments from the US to Canada or Puerto Rico.
     */
    public function invoiceLineTotal(Money $total): self
    {
        $this->invoiceLineTotal = $total;

        return $this;
    }

    /**
     * Additional elements merged recursively into the Shipment container, for options without a dedicated method.
     *
     * @param array<string, mixed> $shipment
     */
    public function with(array $shipment): self
    {
        $this->extra = array_replace_recursive($this->extra, $shipment);

        return $this;
    }

    /**
     * Creates the shipment. The request is never retried automatically.
     */
    public function create(): ShipmentResult
    {
        return $this->client->createShipment($this);
    }

    /**
     * Price of the selected service.
     */
    public function rate(): Rate
    {
        return $this->client->rate($this);
    }

    /**
     * Prices of every UPS service available between the two addresses.
     *
     * @return list<Rate>
     */
    public function shop(): array
    {
        return $this->client->shop($this);
    }

    /**
     * Body of POST /shipments/{version}/ship.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $shipment = $this->shipment(false);
        $format = $this->labelFormat ?? $this->client->config()->labelFormat;

        return ['ShipmentRequest' => Payload::clean([
            'Request' => [
                'RequestOption' => $this->validateCity ? 'validate' : 'nonvalidate',
                'TransactionReference' => ['CustomerContext' => $this->customerContext],
            ],
            'Shipment' => $shipment,
            'LabelSpecification' => [
                'LabelImageFormat' => ['Code' => $format->value],
                'HTTPUserAgent' => $format === LabelFormat::Gif ? 'Mozilla/4.5' : null,
                'LabelStockSize' => ['Height' => (string) $this->labelHeight, 'Width' => '4'],
            ],
        ])];
    }

    /**
     * Body of POST /rating/{version}/{requestoption}.
     *
     * @return array<string, mixed>
     */
    public function toRateArray(bool $withService = true): array
    {
        $shipment = $this->shipment(true);

        if (! $withService) {
            unset($shipment['Service']);
        }

        return ['RateRequest' => Payload::clean([
            'Request' => ['TransactionReference' => ['CustomerContext' => $this->customerContext]],
            'Shipment' => $shipment,
        ])];
    }

    /**
     * @return array<string, mixed>
     */
    private function shipment(bool $forRating): array
    {
        $config = $this->client->config();
        $shipper = $this->shipper ?? $config->requireShipper();
        $recipient = $this->recipient ?? throw InvalidConfiguration::invalid('The UPS shipment has no recipient; call to().');

        if ($this->parcels === []) {
            throw InvalidConfiguration::invalid('The UPS shipment has no parcels; call parcel().');
        }

        $account = $config->requireAccountNumber();
        $charges = [['Type' => '01'] + ($this->transportationPayer ?? ['BillShipper' => ['AccountNumber' => $account]])];

        if ($this->dutiesPayer !== null) {
            $charges[] = ['Type' => '02'] + $this->dutiesPayer;
        }

        $party = static fn(Party $party, bool $residential = false): array => $forRating
            ? ['Name' => $party->name, 'AttentionName' => $party->attentionName ?? $party->name, 'Address' => $party->toUpsAddress($residential)]
            : $party->toUps($residential);

        $shipment = [
            'Description' => $this->description,
            'DocumentsOnlyIndicator' => $this->documentsOnly ? '' : null,
            'Shipper' => $party($shipper) + ['ShipperNumber' => $account],
            'ShipTo' => $party($recipient, true),
            'ShipFrom' => $this->shipFrom !== null ? $party($this->shipFrom) : null,
            'AlternateDeliveryAddress' => $this->accessPointId !== null && $this->accessPointAddress !== null ? Payload::clean([
                'Name' => $this->accessPointAddress->name,
                'AttentionName' => $this->accessPointAddress->attentionName ?? $recipient->name,
                'UPSAccessPointID' => $forRating ? null : $this->accessPointId,
                'Address' => $this->accessPointAddress->toUpsAddress(),
            ]) : null,
            'ShipmentIndicationType' => $this->accessPointId !== null ? [['Code' => $this->accessPointIndication]] : null,
            $forRating ? 'PaymentDetails' : 'PaymentInformation' => ['ShipmentCharge' => $charges],
            'ShipmentRatingOptions' => $this->negotiatedRates ? ['NegotiatedRatesIndicator' => ''] : null,
            'ReferenceNumber' => $forRating ? null : array_map(static fn(string $value): array => ['Value' => $value], $this->references),
            'Service' => ['Code' => $this->service, 'Description' => Service::labelFor($this->service)],
            'InvoiceLineTotal' => $this->invoiceLineTotal?->toUps(),
            'ShipmentServiceOptions' => $this->serviceOptions($forRating, $recipient),
            'ShipmentDate' => $forRating || $this->shipDate === null ? null : CarbonImmutable::instance($this->shipDate)->format('Ymd'),
            'Package' => array_map(fn(Parcel $parcel): array => $this->package($parcel, $forRating), $this->parcels),
        ];

        return array_replace_recursive($shipment, $this->extra);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serviceOptions(bool $forRating, Party $recipient): ?array
    {
        $options = [
            'SaturdayDeliveryIndicator' => $this->saturdayDelivery ? '' : null,
            'COD' => $this->codAmount !== null && ! $forRating ? ['CODFundsCode' => $this->codFundsCode, 'CODAmount' => $this->codAmount->toUps()] : null,
        ];

        if (! $forRating && ($this->customs !== null || $this->paperlessDocumentIds !== [])) {
            $options['InternationalForms'] = $this->internationalForms($recipient);
        }

        $options = Payload::clean($options);

        return $options === [] ? null : $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function internationalForms(Party $recipient): array
    {
        $types = [];
        $forms = [];

        if ($this->customs !== null) {
            $customs = $this->customs;
            $soldTo = $customs->soldTo ?? $recipient;
            $types[] = '01';
            $forms = [
                'Contacts' => ['SoldTo' => $soldTo->toUps()],
                'Product' => array_map(static fn($item): array => Payload::clean([
                    'Description' => [mb_substr($item->description, 0, 35)],
                    'Unit' => [
                        'Number' => (string) $item->quantity,
                        'UnitOfMeasurement' => ['Code' => $item->unit],
                        'Value' => $item->unitValue,
                    ],
                    'CommodityCode' => $item->hsCode,
                    'PartNumber' => $item->partNumber,
                    'OriginCountryCode' => $item->originCountry !== null ? strtoupper($item->originCountry) : null,
                ]), $customs->items),
                'InvoiceNumber' => $customs->invoiceNumber,
                'InvoiceDate' => CarbonImmutable::instance($customs->invoiceDate ?? $this->shipDate ?? CarbonImmutable::now())->format('Ymd'),
                'TermsOfShipment' => $customs->termsOfShipment,
                'ReasonForExport' => $customs->reasonForExport,
                'Comments' => $customs->comments,
                'DeclarationStatement' => $customs->declarationStatement,
                'FreightCharges' => $customs->freightCharges !== null ? ['MonetaryValue' => $customs->freightCharges] : null,
                'InsuranceCharges' => $customs->insuranceCharges !== null ? ['MonetaryValue' => $customs->insuranceCharges] : null,
                'CurrencyCode' => strtoupper($customs->currency),
            ];
        }

        if ($this->paperlessDocumentIds !== []) {
            $types[] = '07';
            $forms['UserCreatedForm'] = ['DocumentID' => $this->paperlessDocumentIds];
        }

        return ['FormType' => $types] + $forms;
    }

    /**
     * @return array<string, mixed>
     */
    private function package(Parcel $parcel, bool $forRating): array
    {
        $config = $this->client->config();
        $dimension = static fn(float $value): string => $forRating ? Payload::number($value) : (string) (int) ceil($value);

        return Payload::clean([
            'Description' => $parcel->description,
            $forRating ? 'PackagingType' : 'Packaging' => ['Code' => $parcel->packagingCode()],
            'Dimensions' => $parcel->hasDimensions() ? [
                'UnitOfMeasurement' => ['Code' => $config->dimensionUnit()],
                'Length' => $dimension((float) $parcel->length),
                'Width' => $dimension((float) $parcel->width),
                'Height' => $dimension((float) $parcel->height),
            ] : null,
            'PackageWeight' => [
                'UnitOfMeasurement' => ['Code' => $config->weightUnit()],
                'Weight' => Payload::number($parcel->weight, 1),
            ],
            'ReferenceNumber' => $parcel->reference !== null && ! $forRating ? [['Value' => $parcel->reference]] : null,
            'PackageServiceOptions' => $parcel->declaredValue !== null ? ['DeclaredValue' => $parcel->declaredValue->toUps()] : null,
        ]);
    }
}
