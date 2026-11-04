<?php

declare(strict_types=1);

namespace Beziworld\Ups;

use Beziworld\Ups\Console\CheckCommand;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the UPS connection manager and the client of the default connection.
 */
final class UpsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ups.php', 'ups');

        $this->app->singleton(UpsManager::class, static fn(Application $app): UpsManager => new UpsManager(
            $app->make(HttpFactory::class),
            $app->make(Config::class),
            $app->make(CacheFactory::class),
            $app->bound(Dispatcher::class) ? $app->make(Dispatcher::class) : null,
        ));

        $this->app->bind(UpsClient::class, static fn(Application $app): UpsClient => $app->make(UpsManager::class)->connection());
        $this->app->bind(UpsConfig::class, static fn(Application $app): UpsConfig => $app->make(UpsClient::class)->config());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/ups.php' => $this->app->configPath('ups.php')], 'ups-config');

            $this->commands([CheckCommand::class]);
        }
    }
}
