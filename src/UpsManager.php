<?php

declare(strict_types=1);

namespace Beziworld\Ups;

use Beziworld\Ups\Exceptions\InvalidConfiguration;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Resolves UPS clients for any number of accounts.
 *
 * Named connections are defined in config/ups.php in the same way as
 * database connections; options outside "connections" are shared defaults.
 * Clients for credentials stored at runtime (for example per tenant) are
 * created with using(). Calls made directly on the manager go to the
 * default connection.
 *
 * @mixin UpsClient
 */
final class UpsManager
{
    /** @var array<string, UpsClient> */
    private array $clients = [];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Config $config,
        private readonly CacheFactory $cache,
        private readonly ?Dispatcher $events = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Client of a configured connection; the default connection when no name is given.
     *
     * @throws InvalidConfiguration When the connection is not defined or incomplete.
     */
    public function connection(?string $name = null): UpsClient
    {
        $name ??= $this->getDefaultConnection();

        return $this->clients[$name] ??= $this->make($this->configFor($name), $name);
    }

    /**
     * Client for credentials provided at runtime, merged with the shared options.
     *
     * @param UpsConfig|array<string, mixed> $config Keys as in a connection: client_id, client_secret, account_number, shipper, ...
     */
    public function using(UpsConfig|array $config, string $name = 'runtime'): UpsClient
    {
        return $this->make($config instanceof UpsConfig ? $config : UpsConfig::fromArray(self::merge($this->shared(), $config)), $name);
    }

    public function getDefaultConnection(): string
    {
        $default = $this->config->get('ups.default');

        return is_string($default) && $default !== '' ? $default : 'default';
    }

    /**
     * Names of the configured connections.
     *
     * @return list<string>
     */
    public function connectionNames(): array
    {
        $connections = $this->config->get('ups.connections');

        return is_array($connections) && $connections !== [] ? array_map(strval(...), array_keys($connections)) : [$this->getDefaultConnection()];
    }

    /**
     * Forgets resolved clients, for example after the configuration changed.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->clients = [];

            return;
        }

        unset($this->clients[$name]);
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $callable = [$this->connection(), $method];

        if (! is_callable($callable)) {
            throw new \BadMethodCallException(sprintf('Method %s::%s does not exist.', UpsClient::class, $method));
        }

        return $callable(...$arguments);
    }

    private function make(UpsConfig $config, string $name): UpsClient
    {
        return new UpsClient($config, $this->http, $this->cache->store($config->cacheStore), $this->events, $name, $this->logger);
    }

    private function configFor(string $name): UpsConfig
    {
        $connections = $this->config->get('ups.connections');

        if (! is_array($connections) || $connections === []) {
            if ($name !== $this->getDefaultConnection()) {
                throw InvalidConfiguration::unknownConnection($name);
            }

            return UpsConfig::fromArray($this->shared());
        }

        $connection = $connections[$name] ?? null;

        if (! is_array($connection)) {
            throw InvalidConfiguration::unknownConnection($name);
        }

        return UpsConfig::fromArray(self::merge($this->shared(), $connection));
    }

    /**
     * Applies connection options over the shared ones; empty values (unset environment variables) do not override.
     *
     * @param array<string, mixed> $shared
     * @param array<array-key, mixed> $connection
     * @return array<string, mixed>
     */
    private static function merge(array $shared, array $connection): array
    {
        foreach ($connection as $key => $value) {
            if ($value !== null && $value !== '') {
                $shared[(string) $key] = $value;
            }
        }

        return $shared;
    }

    /**
     * Options shared by every connection: everything outside "default" and "connections".
     *
     * @return array<string, mixed>
     */
    private function shared(): array
    {
        $config = $this->config->get('ups', []);
        $config = is_array($config) ? $config : [];
        unset($config['default'], $config['connections']);

        /** @var array<string, mixed> $config */
        return $config;
    }
}
