<?php

declare(strict_types=1);

namespace Beziworld\Ups\Console;

use Beziworld\Ups\Exceptions\UpsException;
use Beziworld\Ups\Tracking\TrackingPoller;
use Illuminate\Console\Command;

/**
 * Tracks UPS packages and dispatches ShipmentStatusChanged for every status change.
 */
final class TrackCommand extends Command
{
    /** @var string */
    protected $signature = 'ups:track
        {numbers?* : Tracking numbers; the numbers returned by the configured resolver when omitted}
        {--connection= : Configured connection; the default one when omitted}';

    /** @var string */
    protected $description = 'Detect UPS package status changes and dispatch ShipmentStatusChanged events';

    public function handle(TrackingPoller $poller): int
    {
        $numbers = $this->argument('numbers');
        $numbers = is_array($numbers) && $numbers !== [] ? $numbers : null;
        $connection = $this->option('connection');

        try {
            $result = $poller->poll($numbers, is_string($connection) && $connection !== '' ? $connection : null);
        } catch (UpsException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result->failures as $number => $message) {
            $this->components->error(sprintf('%s: %s', $number, $message));
        }

        $this->components->info(sprintf(
            'UPS: %d package(s) checked, %d status change(s) dispatched, %d failed.',
            $result->checked,
            count($result->changed),
            count($result->failures),
        ));

        return $result->failed() ? self::FAILURE : self::SUCCESS;
    }
}
