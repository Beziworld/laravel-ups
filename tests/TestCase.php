<?php

declare(strict_types=1);

namespace Beziworld\Ups\Tests;

use Beziworld\Ups\UpsServiceProvider;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string HOST = 'https://wwwcie.ups.com';

    public const string API = 'https://wwwcie.ups.com/api';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [UpsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('ups.retry_delay', 0);
        $app['config']->set('ups.connections.default', [
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'account_number' => 'A1B2C3',
            'sandbox' => true,
            'shipper' => [
                'name' => 'ACME Sp. z o.o.',
                'attention_name' => 'Jan Nowak',
                'phone' => '+48 500 600 700',
                'email' => 'shop@example.com',
                'address' => 'ul. Prosta 1',
                'city' => 'Warszawa',
                'postal_code' => '00-001',
                'country_code' => 'PL',
            ],
        ]);
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function fixture(string $name): array
    {
        $data = json_decode((string) file_get_contents(__DIR__ . '/Fixtures/' . $name . '.json'), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Fakes the OAuth endpoint together with the given API stubs.
     *
     * @param array<string, mixed> $stubs
     */
    protected function fakeUps(array $stubs = []): void
    {
        Http::fake([self::HOST . '/security/v1/oauth/token' => Http::response(self::fixture('token'))] + $stubs);
    }
}
