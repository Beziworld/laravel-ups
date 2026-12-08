<?php

declare(strict_types=1);

namespace Beziworld\Ups;

use Beziworld\Ups\Data\AccessPoint;
use Beziworld\Ups\Data\AccessToken;
use Beziworld\Ups\Data\AddressValidationResult;
use Beziworld\Ups\Data\Label;
use Beziworld\Ups\Data\PaperlessDocument;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Data\PickupConfirmation;
use Beziworld\Ups\Data\PickupPiece;
use Beziworld\Ups\Data\PickupRequest;
use Beziworld\Ups\Data\Rate;
use Beziworld\Ups\Data\ShipmentResult;
use Beziworld\Ups\Data\TrackedPackage;
use Beziworld\Ups\Data\VoidResult;
use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Events\PickupScheduled;
use Beziworld\Ups\Events\ShipmentCreated;
use Beziworld\Ups\Events\ShipmentVoided;
use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Exceptions\AuthenticationException;
use Beziworld\Ups\Shipments\ShipmentBuilder;
use Beziworld\Ups\Support\HttpLogger;
use Beziworld\Ups\Support\Payload;
use Beziworld\Ups\Support\RetryPolicy;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

/**
 * Client of the UPS REST APIs for one account.
 *
 * Access tokens (client credentials grant) are cached until shortly before
 * they expire. Read-only calls (rating, tracking, address validation,
 * locator, label recovery) and token requests are retried on connection
 * errors, HTTP 429 and 5xx with an exponential delay;
 * calls that create or change something (shipments, voids, pickups,
 * paperless documents) are sent exactly once. A request rejected with
 * HTTP 401 is repeated once with a new token, because UPS did not process it.
 */
final class UpsClient
{
    private ?AccessToken $token = null;

    public function __construct(
        private readonly UpsConfig $config,
        private readonly HttpFactory $http,
        private readonly Repository $cache,
        private readonly ?Dispatcher $events = null,
        private readonly string $connection = 'default',
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): UpsConfig
    {
        return $this->config;
    }

    public function connectionName(): string
    {
        return $this->connection;
    }

    /**
     * Starts a shipment builder bound to this account.
     */
    public function shipment(): ShipmentBuilder
    {
        return new ShipmentBuilder($this);
    }

    /**
     * Creates a shipment and returns its tracking numbers, decoded labels and documents.
     *
     * @param ShipmentBuilder|array<string, mixed> $shipment A builder or a complete ShipmentRequest body.
     */
    public function createShipment(ShipmentBuilder|array $shipment): ShipmentResult
    {
        $body = $shipment instanceof ShipmentBuilder ? $shipment->toArray() : $shipment;
        $result = ShipmentResult::fromArray($this->json('POST', '/shipments/' . $this->config->version('ship') . '/ship', $body, write: true));

        $this->events?->dispatch(new ShipmentCreated($this->connection, $result));

        return $result;
    }

    /**
     * Voids (cancels) a shipment or some of its packages.
     *
     * @param list<string> $trackingNumbers Packages to void; the whole shipment when empty.
     */
    public function voidShipment(string $shipmentId, array $trackingNumbers = []): VoidResult
    {
        $query = match (count($trackingNumbers)) {
            0 => [],
            1 => ['trackingnumber' => $trackingNumbers[0]],
            default => ['trackingnumber' => '[' . implode(',', array_map(static fn(string $number): string => '"' . $number . '"', $trackingNumbers)) . ']'],
        };

        $result = VoidResult::fromArray($shipmentId, $this->json('DELETE', '/shipments/' . $this->config->version('void') . '/void/cancel/' . rawurlencode($shipmentId), query: $query, write: true));

        $this->events?->dispatch(new ShipmentVoided($this->connection, $result));

        return $result;
    }

    /**
     * Downloads the label of an existing package again, optionally in another format (including PDF).
     *
     * @return list<Label>
     */
    public function recoverLabel(string $trackingNumber, LabelFormat $format = LabelFormat::Pdf): array
    {
        $data = $this->json('POST', '/labels/' . $this->config->version('label_recovery') . '/recovery', ['LabelRecoveryRequest' => Payload::clean([
            'LabelSpecification' => [
                'HTTPUserAgent' => $format === LabelFormat::Gif ? 'Mozilla/4.5' : null,
                'LabelImageFormat' => ['Code' => $format->value],
                'LabelStockSize' => $format->isThermal() ? ['Height' => '6', 'Width' => '4'] : null,
            ],
            'TrackingNumber' => $trackingNumber,
        ])]);

        $labels = [];

        foreach (Payload::items($data, 'LabelRecoveryResponse.LabelResults') as $result) {
            $labels[] = Label::fromUps(Payload::string($result, 'TrackingNumber') ?? $trackingNumber, Payload::array($result, 'LabelImage'));
        }

        return $labels;
    }

    /**
     * Price of the service selected on the builder.
     *
     * @param ShipmentBuilder|array<string, mixed> $shipment A builder or a complete RateRequest body.
     *
     * @throws ApiException When UPS returns no rate.
     */
    public function rate(ShipmentBuilder|array $shipment): Rate
    {
        return $this->rates('Rate', $shipment instanceof ShipmentBuilder ? $shipment->toRateArray() : $shipment)[0]
            ?? throw ApiException::malformed('no RatedShipment returned');
    }

    /**
     * Prices of every service available for the shipment, cheapest first.
     *
     * @param ShipmentBuilder|array<string, mixed> $shipment
     * @return list<Rate>
     */
    public function shop(ShipmentBuilder|array $shipment): array
    {
        $rates = $this->rates('Shop', $shipment instanceof ShipmentBuilder ? $shipment->toRateArray(false) : $shipment);
        usort($rates, static fn(Rate $a, Rate $b): int => (float) $a->price()->amount <=> (float) $b->price()->amount);

        return $rates;
    }

    /**
     * Tracking state of a package.
     *
     * @throws ApiException With httpStatus() 404 when UPS does not know the number.
     */
    public function track(string $trackingNumber, bool $withMilestones = false): TrackedPackage
    {
        $packages = $this->trackShipment($trackingNumber, $withMilestones);

        foreach ($packages as $package) {
            if (strcasecmp($package->trackingNumber, $trackingNumber) === 0) {
                return $package;
            }
        }

        return $packages[0] ?? throw new ApiException(sprintf('UPS returned no tracking data for %s.', $trackingNumber), 404);
    }

    /**
     * Tracking state of every package of the shipment the number belongs to.
     *
     * @return list<TrackedPackage>
     */
    public function trackShipment(string $trackingNumber, bool $withMilestones = false): array
    {
        return $this->trackedPackages($this->json('GET', '/track/' . $this->config->version('tracking') . '/details/' . rawurlencode($trackingNumber), query: [
            'locale' => $this->config->locale,
            'returnSignature' => 'false',
            'returnMilestones' => $withMilestones ? 'true' : 'false',
            'returnPOD' => 'false',
        ]));
    }

    /**
     * Packages shipped with the given reference number.
     *
     * @return list<TrackedPackage>
     */
    public function trackByReference(string $reference, ?DateTimeInterface $from = null, ?DateTimeInterface $to = null, ?string $destinationCountry = null, ?string $destinationPostalCode = null): array
    {
        return $this->trackedPackages($this->json('GET', '/track/' . $this->config->version('tracking') . '/reference/details/' . rawurlencode($reference), query: array_filter([
            'locale' => $this->config->locale,
            'fromPickUpDate' => $from !== null ? CarbonImmutable::instance($from)->format('Ymd') : null,
            'toPickUpDate' => $to !== null ? CarbonImmutable::instance($to)->format('Ymd') : null,
            'destCountry' => $destinationCountry,
            'destZip' => $destinationPostalCode,
            'shipperNumber' => $this->config->accountNumber,
        ], static fn(?string $value): bool => $value !== null)));
    }

    /**
     * Validates and classifies an address (street level validation covers the US and Puerto Rico).
     */
    public function validateAddress(Party $address, bool $classify = true, int $maxCandidates = 15): AddressValidationResult
    {
        return AddressValidationResult::fromArray($this->json('POST', '/addressvalidation/' . $this->config->version('address_validation') . '/' . ($classify ? '3' : '1'), [
            'XAVRequest' => ['AddressKeyFormat' => Payload::clean([
                'ConsigneeName' => $address->name,
                'AddressLine' => $address->addressLines,
                'PoliticalDivision2' => $address->city,
                'PoliticalDivision1' => $address->stateCode,
                'PostcodePrimaryLow' => $address->postalCode,
                'CountryCode' => strtoupper($address->countryCode),
            ])],
        ], query: ['maximumcandidatelistsize' => (string) max(0, min(50, $maxCandidates))]));
    }

    /**
     * Active UPS Access Points near an address.
     *
     * @return list<AccessPoint>
     */
    public function accessPoints(Party $near, int $limit = 10, int $radius = 25): array
    {
        return $this->locate(['AddressKeyFormat' => Payload::clean([
            'AddressLine' => $near->addressLines[0] ?? null,
            'PoliticalDivision2' => $near->city,
            'PoliticalDivision1' => $near->stateCode,
            'PostcodePrimaryLow' => $near->postalCode,
            'CountryCode' => strtoupper($near->countryCode),
        ])], [], $limit, $radius);
    }

    /**
     * Active UPS Access Points near coordinates.
     *
     * @return list<AccessPoint>
     */
    public function accessPointsNear(float $latitude, float $longitude, string $countryCode, int $limit = 10, int $radius = 25): array
    {
        return $this->locate([
            'Geocode' => ['Latitude' => (string) $latitude, 'Longitude' => (string) $longitude],
            'AddressKeyFormat' => ['CountryCode' => strtoupper($countryCode)],
        ], [], $limit, $radius);
    }

    /**
     * One UPS Access Point by its public id.
     */
    public function accessPoint(string $id, string $countryCode): ?AccessPoint
    {
        return $this->locate(['AddressKeyFormat' => ['CountryCode' => strtoupper($countryCode)]], ['PublicAccessPointID' => $id], 1, 100)[0] ?? null;
    }

    /**
     * Schedules an on-call courier pickup. The request is never retried automatically.
     */
    public function schedulePickup(PickupRequest $pickup): PickupConfirmation
    {
        $address = $pickup->address ?? $this->config->requireShipper();
        $time = static fn(string $value): string => str_pad(preg_replace('/\D/', '', $value) ?? '', 4, '0', STR_PAD_LEFT);

        $body = ['PickupCreationRequest' => Payload::clean([
            'RatePickupIndicator' => $pickup->rate ? 'Y' : 'N',
            'Shipper' => ['Account' => ['AccountNumber' => $this->config->requireAccountNumber(), 'AccountCountryCode' => strtoupper(($this->config->shipper ?? $address)->countryCode)]],
            'PickupDateInfo' => [
                'CloseTime' => $time($pickup->closeTime),
                'ReadyTime' => $time($pickup->readyTime),
                'PickupDate' => CarbonImmutable::instance($pickup->date)->format('Ymd'),
            ],
            'PickupAddress' => [
                'CompanyName' => mb_substr($address->name, 0, 27),
                'ContactName' => mb_substr($address->attentionName ?? $address->name, 0, 22),
                'AddressLine' => $address->addressLines,
                'Room' => $pickup->room,
                'Floor' => $pickup->floor,
                'City' => $address->city,
                'StateProvince' => $address->stateCode,
                'PostalCode' => $address->postalCode,
                'CountryCode' => strtoupper($address->countryCode),
                'ResidentialIndicator' => $address->residential ? 'Y' : 'N',
                'PickupPoint' => $pickup->pickupPoint,
                'Phone' => ['Number' => $address->phone ?? ''],
            ],
            'AlternateAddressIndicator' => $pickup->address !== null ? 'Y' : 'N',
            'PickupPiece' => array_map(static fn(PickupPiece $piece): array => [
                'ServiceCode' => $piece->serviceCode(),
                'Quantity' => (string) $piece->quantity,
                'DestinationCountryCode' => strtoupper($piece->destinationCountryCode),
                'ContainerCode' => $piece->containerCode,
            ], $pickup->pieces),
            'TotalWeight' => $pickup->totalWeight !== null ? ['Weight' => Payload::number($pickup->totalWeight, 1), 'UnitOfMeasurement' => $this->config->weightUnit()] : null,
            'OverweightIndicator' => $pickup->overweight ? 'Y' : 'N',
            'TrackingData' => array_map(static fn(string $number): array => ['TrackingNumber' => $number], $pickup->trackingNumbers),
            'PaymentMethod' => $pickup->paymentMethod,
            'SpecialInstruction' => $pickup->specialInstruction,
            'ReferenceNumber' => $pickup->reference,
        ])];

        $confirmation = PickupConfirmation::fromArray($this->json('POST', '/pickupcreation/' . $this->config->version('pickup') . '/pickup', $body, write: true));

        $this->events?->dispatch(new PickupScheduled($this->connection, $confirmation));

        return $confirmation;
    }

    /**
     * Cancels a scheduled pickup by its PRN.
     */
    public function cancelPickup(string $prn): void
    {
        $this->send('DELETE', '/shipments/' . $this->config->version('pickup') . '/pickup/02', headers: ['Prn' => $prn], write: true);
    }

    /**
     * Uploads trade documents to UPS Forms History and returns their document ids.
     *
     * @param list<PaperlessDocument> $documents Up to 13 documents.
     * @return list<string>
     */
    public function uploadDocuments(array $documents): array
    {
        $account = $this->config->requireAccountNumber();
        $data = $this->json('POST', '/paperlessdocuments/' . $this->config->version('paperless') . '/upload', ['UploadRequest' => [
            'ShipperNumber' => $account,
            'UserCreatedForm' => array_map(static fn(PaperlessDocument $document): array => [
                'UserCreatedFormFileName' => $document->fileName,
                'UserCreatedFormFile' => base64_encode($document->content),
                'UserCreatedFormFileFormat' => $document->format,
                'UserCreatedFormDocumentType' => $document->type,
            ], $documents),
        ]], headers: ['ShipperNumber' => $account], write: true);

        $ids = Payload::get($data, 'UploadResponse.FormsHistoryDocumentID.DocumentID');

        return is_array($ids) ? array_values(array_map(strval(...), array_filter($ids, is_scalar(...)))) : (is_scalar($ids) ? [(string) $ids] : []);
    }

    /**
     * Links uploaded documents to a shipment that was created without them; returns the forms group id.
     *
     * @param list<string> $documentIds
     * @param list<string> $trackingNumbers
     */
    public function attachDocuments(array $documentIds, string $shipmentId, DateTimeInterface $shippedAt, array $trackingNumbers = []): ?string
    {
        $account = $this->config->requireAccountNumber();
        $data = $this->json('POST', '/paperlessdocuments/' . $this->config->version('paperless') . '/image', ['PushToImageRepositoryRequest' => Payload::clean([
            'ShipperNumber' => $account,
            'FormsHistoryDocumentID' => ['DocumentID' => $documentIds],
            'ShipmentIdentifier' => $shipmentId,
            'ShipmentDateAndTime' => CarbonImmutable::instance($shippedAt)->format('Y-m-d-H.i.s'),
            'ShipmentType' => '1',
            'TrackingNumber' => $trackingNumbers === [] ? [$shipmentId] : $trackingNumbers,
        ])], headers: ['ShipperNumber' => $account], write: true);

        return Payload::string($data, 'PushToImageRepositoryResponse.FormsGroupID');
    }

    /**
     * Deletes an uploaded document from UPS Forms History.
     */
    public function deleteDocument(string $documentId): void
    {
        $this->send('DELETE', '/paperlessdocuments/' . $this->config->version('paperless') . '/DocumentId/ShipperNumber', headers: [
            'ShipperNumber' => $this->config->requireAccountNumber(),
            'DocumentId' => $documentId,
        ], write: true);
    }

    /**
     * Sends any request to the UPS API (path relative to /api) and returns the decoded body.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     * @param bool $write true for calls with side effects: they are never retried.
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $path, array $body = [], array $query = [], bool $write = true): array
    {
        return $this->json(strtoupper($method), '/' . ltrim($path, '/'), $body, $query, write: $write);
    }

    /**
     * Returns a valid access token, requesting a new one when the cached token is missing or about to expire.
     *
     * @throws AuthenticationException When UPS rejects the credentials.
     */
    public function accessToken(): string
    {
        $token = $this->token ?? $this->cachedToken();

        if ($token !== null && $token->isValid()) {
            return ($this->token = $token)->accessToken;
        }

        $token = $this->requestToken();
        $this->token = $token;
        $this->cache->put($this->cacheKey(), $token->toArray(), max(60, (int) CarbonImmutable::now()->diffInSeconds($token->expiresAt, false)));

        return $token->accessToken;
    }

    public function forgetToken(): void
    {
        $this->token = null;
        $this->cache->forget($this->cacheKey());
    }

    private function requestToken(): AccessToken
    {
        try {
            $request = $this->http->createPendingRequest()
                ->timeout($this->config->timeout)
                ->withBasicAuth($this->config->clientId, $this->config->clientSecret)
                ->acceptJson()
                ->asForm();

            if ($this->config->accountNumber !== null) {
                $request = $request->withHeaders(['x-merchant-id' => $this->config->accountNumber]);
            }

            if ($this->logger !== null) {
                $request = $request->withMiddleware(HttpLogger::middleware($this->logger, 'UPS'));
            }

            // A token request has no side effects, so it is safe to repeat.
            $request = $this->config->retryPolicy()->apply($request);

            $response = $request->post($this->config->host() . '/security/v1/oauth/token', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException $exception) {
            throw ApiException::transport($exception);
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if (! $response->successful() || ! is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            if ($response->status() === 429) {
                throw ApiException::fromResponse($data, 429, self::retryAfter($response));
            }

            throw AuthenticationException::rejected($response->status(), ApiException::parseErrors($data));
        }

        return AccessToken::fromArray($data);
    }

    private function cachedToken(): ?AccessToken
    {
        $cached = $this->cache->get($this->cacheKey());

        return is_array($cached) ? AccessToken::fromArray($cached) : null;
    }

    private function cacheKey(): string
    {
        return sprintf('%s:%s:%s:%s', $this->config->cachePrefix, $this->config->sandbox ? 'cie' : 'production', $this->config->clientId, $this->config->accountNumber ?? '-');
    }

    /**
     * @param array<string, mixed> $body
     * @return list<Rate>
     */
    private function rates(string $option, array $body): array
    {
        $data = $this->json('POST', '/rating/' . $this->config->version('rating') . '/' . $option, $body);

        return array_values(array_filter(array_map(Rate::fromArray(...), Payload::items($data, 'RateResponse.RatedShipment'))));
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<TrackedPackage>
     */
    private function trackedPackages(array $data): array
    {
        $packages = [];

        foreach (Payload::items($data, 'trackResponse.shipment') as $shipment) {
            foreach (Payload::items($shipment, 'package') as $package) {
                $packages[] = TrackedPackage::fromArray($package, $this->config->timezone);
            }
        }

        return $packages;
    }

    /**
     * @param array<string, mixed> $origin
     * @param array<string, string> $accessPointSearch
     * @return list<AccessPoint>
     */
    private function locate(array $origin, array $accessPointSearch, int $limit, int $radius): array
    {
        $limit = (string) max(1, min(50, $limit));
        $data = $this->json('POST', '/locations/' . $this->config->version('locator') . '/search/availabilities/64', ['LocatorRequest' => [
            'Request' => ['RequestAction' => 'Locator'],
            'OriginAddress' => $origin + ['MaximumListSize' => $limit],
            'Translate' => ['Locale' => $this->config->locale],
            'UnitOfMeasurement' => ['Code' => $this->config->units === UpsConfig::UNITS_METRIC ? 'KM' : 'MI'],
            'LocationSearchCriteria' => [
                'MaximumListSize' => $limit,
                'SearchRadius' => (string) max(1, min(999, $radius)),
                'AccessPointSearch' => ['AccessPointStatus' => '01'] + $accessPointSearch,
            ],
        ]], query: ['Locale' => $this->config->locale]);

        $response = Payload::array($data, 'LocatorResponse');

        if (Payload::string($response, 'Response.ResponseStatusCode') === '0') {
            throw new ApiException(sprintf('UPS Locator failed: %s %s', Payload::string($response, 'Response.Error.ErrorCode') ?? '', Payload::string($response, 'Response.Error.ErrorDescription') ?? ''), 200, [[
                'code' => Payload::string($response, 'Response.Error.ErrorCode'),
                'message' => Payload::string($response, 'Response.Error.ErrorDescription') ?? 'Locator request failed',
            ]]);
        }

        return array_map(AccessPoint::fromArray(...), Payload::items($response, 'SearchResults.DropLocation'));
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     * @param array<string, string> $headers
     * @return array<array-key, mixed>
     */
    private function json(string $method, string $path, array $body = [], array $query = [], array $headers = [], bool $write = false): array
    {
        $data = $this->send($method, $path, $body, $query, $headers, $write)->json();

        return is_array($data) ? $data : [];
    }

    /**
     * Executes a request and converts failures into exceptions.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $query
     * @param array<string, string> $headers
     */
    private function send(string $method, string $path, array $body = [], array $query = [], array $headers = [], bool $write = false): Response
    {
        // Calls that create, void or cancel something are sent once; only reads are repeated after a transient failure.
        $policy = $this->config->retryPolicy();
        $attempts = $write ? 1 : $policy->attempts;
        $refreshed = false;

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->api()->withHeaders($headers)->send($method, $path . ($query !== [] ? '?' . http_build_query($query) : ''), $body === [] ? [] : ['json' => $body]);
            } catch (ConnectionException $exception) {
                if ($attempt < $attempts) {
                    Sleep::usleep($policy->delay($attempt) * 1000);

                    continue;
                }

                throw ApiException::transport($exception);
            }

            if ($response->successful()) {
                return $response;
            }

            if ($response->status() === 401 && ! $refreshed) {
                // A request rejected for authentication was not processed, so repeating it is safe.
                $refreshed = true;
                $this->forgetToken();
                $attempt--;

                continue;
            }

            if (RetryPolicy::isTransientResponse($response) && $attempt < $attempts) {
                Sleep::usleep($policy->delay($attempt) * 1000);

                continue;
            }

            $payload = $response->json();

            throw ApiException::fromResponse(is_array($payload) ? $payload : [], $response->status(), self::retryAfter($response));
        }
    }

    private function api(): PendingRequest
    {
        $request = $this->http->createPendingRequest();

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'UPS'));
        }

        return $request
            ->baseUrl($this->config->apiUrl())
            ->timeout($this->config->timeout)
            ->withToken($this->accessToken())
            ->acceptJson()
            ->withHeaders([
                'transId' => Str::replace('-', '', (string) Str::uuid()),
                'transactionSrc' => $this->config->transactionSource,
            ]);
    }

    private static function retryAfter(Response $response): ?int
    {
        $value = $response->header('Retry-After');

        return is_numeric($value) ? (int) $value : null;
    }
}
