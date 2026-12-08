<?php

declare(strict_types=1);

namespace Beziworld\Ups\Console;

use Beziworld\Ups\Exceptions\UpsException;
use Beziworld\Ups\UpsManager;
use Illuminate\Console\Command;

/**
 * Verifies the OAuth credentials of one or every configured connection without side effects.
 *
 * A token request is the cheapest authenticated call of the UPS APIs, so
 * the command also serves as the "ups:ping" health check.
 */
final class CheckCommand extends Command
{
    /** @var string */
    protected $signature = 'ups:check {connection? : Connection name; every connection when omitted}';

    /** @var array<string> */
    protected $aliases = ['ups:ping'];

    /** @var string */
    protected $description = 'Request a UPS OAuth token for the configured connections';

    public function handle(UpsManager $manager): int
    {
        $argument = $this->argument('connection');
        $names = is_string($argument) && $argument !== '' ? [$argument] : $manager->connectionNames();
        $failed = false;

        foreach ($names as $name) {
            try {
                $client = $manager->connection($name);
                $client->forgetToken();
                $client->accessToken();
                $this->components->info(sprintf('%s: token issued by %s.', $name, $client->config()->host()));
            } catch (UpsException $exception) {
                $failed = true;
                $this->components->error(sprintf('%s: %s', $name, $exception->getMessage()));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
