<?php

declare(strict_types=1);

namespace Beziworld\Ups;

use Beziworld\Ups\Console\CheckCommand;
use Beziworld\Ups\Console\TrackCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the UPS connection manager, the client of the default connection,
 * the console commands and the "about" section.
 */
final class UpsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ups.php', 'ups');

        $this->app->singleton(UpsManager::class, static function (Application $app): UpsManager {
            $channel = $app->make(Config::class)->get('ups.log.channel');
            $logger = is_string($channel) && $channel !== '' ? $app->make('log')->channel($channel) : null;

            return new UpsManager(
                $app->make(HttpFactory::class),
                $app->make(Config::class),
                $app->make(CacheFactory::class),
                $app->bound(Dispatcher::class) ? $app->make(Dispatcher::class) : null,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });

        $this->app->bind(UpsClient::class, static fn(Application $app): UpsClient => $app->make(UpsManager::class)->connection());
        $this->app->bind(UpsConfig::class, static fn(Application $app): UpsConfig => $app->make(UpsClient::class)->config());
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/ups.php' => $this->app->configPath('ups.php')], 'ups-config');

            $this->commands([CheckCommand::class, TrackCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "UPS" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('UPS', function (): array {
            $config = $this->app->make(Config::class);
            $default = $config->get('ups.default');
            $default = is_string($default) && $default !== '' ? $default : 'default';
            $connections = $config->get('ups.connections');
            $connections = is_array($connections) ? $connections : [];
            $connection = is_array($connections[$default] ?? null) ? $connections[$default] : [];
            $value = static fn(string $key): mixed => $connection[$key] ?? $config->get('ups.' . $key);
            $configured = static fn(string $key): bool => is_scalar($value($key)) && trim((string) $value($key)) !== '';
            $resolver = $config->get('ups.tracking.resolver');

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-ups')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-ups')
                    : 'unknown',
                'Environment' => filter_var($value('sandbox') ?? false, FILTER_VALIDATE_BOOL) ? 'sandbox (CIE)' : 'production',
                'Credentials' => $configured('client_id') && $configured('client_secret')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Connections' => max(1, count($connections)),
                'Tracking resolver' => is_string($resolver) && $resolver !== '' ? $resolver : 'none',
                'Log channel' => is_string($channel = $config->get('ups.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
