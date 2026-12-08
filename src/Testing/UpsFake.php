<?php

declare(strict_types=1);

namespace Beziworld\Ups\Testing;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the UPS client.
 *
 * It works at the HTTP layer: it registers canned UPS responses (including
 * the OAuth token endpoint) for the CIE and production hosts on the
 * application's HTTP client factory, so the real client, its builders and
 * its data objects run unchanged while no request leaves the test.
 * Assertions inspect only the requests sent to the UPS hosts.
 */
final class UpsFake
{
    /** @var list<string> */
    public const array HOSTS = ['https://wwwcie.ups.com', 'https://onlinetools.ups.com'];

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by a path pattern such as "/api/track/*" or "/api/shipments/*\/ship".
     *        An array becomes a JSON response with HTTP 200.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            foreach (self::HOSTS as $host) {
                $stubs[$host . '/' . ltrim($path, '/')] = is_array($response) ? HttpFactory::response($response) : $response;
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one UPS request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching UPS request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected UPS request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d UPS requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that a shipment was created, optionally matching the decoded ShipmentRequest body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && preg_match('#/api/shipments/[^/]+/ship$#', self::path($request)) === 1
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that a shipment was voided, optionally the one with the given identification number.
     */
    public function assertShipmentVoided(?string $shipmentId = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'DELETE'
            && preg_match('#/api/shipments/[^/]+/void/cancel/([^/]+)$#', self::path($request), $matches) === 1
            && ($shipmentId === null || rawurldecode($matches[1]) === $shipmentId));
    }

    /**
     * Asserts that the label of an existing package was requested, optionally for the given tracking number.
     */
    public function assertLabelRequested(?string $trackingNumber = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && preg_match('#/api/labels/[^/]+/recovery$#', self::path($request)) === 1
            && ($trackingNumber === null || ($request->data()['LabelRecoveryRequest']['TrackingNumber'] ?? null) === $trackingNumber));
    }

    /**
     * Requests sent to UPS, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), self::HOSTS);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Canned responses in the shape returned by the UPS APIs.
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function defaults(): array
    {
        $success = ['ResponseStatus' => ['Code' => '1', 'Description' => 'Success']];
        $trackingNumber = '1Z12345E6605272234';

        return [
            '/security/v1/oauth/token' => ['token_type' => 'Bearer', 'access_token' => 'fake-ups-token', 'expires_in' => '14399', 'status' => 'approved'],
            '/api/shipments/*/ship' => ['ShipmentResponse' => [
                'Response' => $success,
                'ShipmentResults' => [
                    'ShipmentCharges' => ['TotalCharges' => ['CurrencyCode' => 'EUR', 'MonetaryValue' => '41.20']],
                    'BillingWeight' => ['UnitOfMeasurement' => ['Code' => 'KGS'], 'Weight' => '3.0'],
                    'ShipmentIdentificationNumber' => $trackingNumber,
                    'PackageResults' => [[
                        'TrackingNumber' => $trackingNumber,
                        'ShippingLabel' => ['ImageFormat' => ['Code' => 'GIF'], 'GraphicImage' => 'R0lGODlhLWxhYmVs'],
                    ]],
                ],
            ]],
            '/api/shipments/*/void/cancel/*' => ['VoidShipmentResponse' => [
                'Response' => $success,
                'SummaryResult' => ['Status' => ['Code' => '1', 'Description' => 'Voided']],
            ]],
            '/api/shipments/*/pickup/*' => ['PickupCancelResponse' => ['Response' => $success]],
            '/api/labels/*/recovery' => ['LabelRecoveryResponse' => [
                'Response' => $success,
                'ShipmentIdentificationNumber' => $trackingNumber,
                'LabelResults' => [['TrackingNumber' => $trackingNumber, 'LabelImage' => ['LabelImageFormat' => ['Code' => 'PDF'], 'GraphicImage' => 'JVBERi0xLjcgbGFiZWw=']]],
            ]],
            '/api/rating/*' => ['RateResponse' => [
                'Response' => $success,
                'RatedShipment' => [[
                    'Service' => ['Code' => '11', 'Description' => ''],
                    'BillingWeight' => ['UnitOfMeasurement' => ['Code' => 'KGS'], 'Weight' => '3.0'],
                    'TransportationCharges' => ['CurrencyCode' => 'EUR', 'MonetaryValue' => '41.20'],
                    'TotalCharges' => ['CurrencyCode' => 'EUR', 'MonetaryValue' => '41.20'],
                ]],
            ]],
            '/api/track/*' => ['trackResponse' => ['shipment' => [[
                'inquiryNumber' => $trackingNumber,
                'package' => [[
                    'trackingNumber' => $trackingNumber,
                    'activity' => [[
                        'location' => ['address' => ['city' => 'Warszawa', 'postalCode' => '00-001', 'countryCode' => 'PL']],
                        'status' => ['type' => 'I', 'description' => 'Arrived at Facility', 'code' => 'AR', 'statusCode' => '005'],
                        'date' => '20261102',
                        'time' => '081500',
                        'gmtOffset' => '+01:00',
                    ]],
                    'currentStatus' => ['code' => '005', 'description' => 'In Transit', 'type' => 'I'],
                    'service' => ['code' => '011', 'description' => 'UPS Standard'],
                ]],
            ]]]],
            '/api/addressvalidation/*' => ['XAVResponse' => ['Response' => $success, 'ValidAddressIndicator' => '', 'Candidate' => []]],
            '/api/locations/*' => ['LocatorResponse' => [
                'Response' => ['ResponseStatusCode' => '1', 'ResponseStatusDescription' => 'Success'],
                'SearchResults' => ['DropLocation' => []],
            ]],
            '/api/pickupcreation/*' => ['PickupCreationResponse' => ['Response' => $success, 'PRN' => '2929602E9CP']],
            '/api/paperlessdocuments/*/upload' => ['UploadResponse' => ['Response' => $success, 'FormsHistoryDocumentID' => ['DocumentID' => ['2026-11-04-10.00.00.000000']]]],
            '/api/paperlessdocuments/*/image' => ['PushToImageRepositoryResponse' => ['Response' => $success, 'FormsGroupID' => '8D7A2B5E9C2D41F1A9C0']],
            '/api/paperlessdocuments/*' => ['DeleteResponse' => ['Response' => $success]],
        ];
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
