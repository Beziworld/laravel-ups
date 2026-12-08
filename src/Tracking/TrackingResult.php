<?php

declare(strict_types=1);

namespace Beziworld\Ups\Tracking;

/**
 * Outcome of one tracking run.
 */
final readonly class TrackingResult
{
    /**
     * @param int $checked Number of tracking numbers queried.
     * @param list<string> $changed Tracking numbers whose status changed and for which an event was dispatched.
     * @param array<string, string> $failures Error messages keyed by tracking number.
     */
    public function __construct(
        public int $checked = 0,
        public array $changed = [],
        public array $failures = [],
    ) {}

    public function failed(): bool
    {
        return $this->failures !== [];
    }
}
