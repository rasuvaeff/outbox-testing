<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The clock a scenario hands to the storage under test, and it is wrong on
 * purpose: weeks after every moment the scenarios use.
 *
 * The age of a claim is counted from the moment passed to `claimReady()`. A
 * storage that stamps claims with a clock of its own reads this one, and its
 * claims are then never stale when a scenario expects them to be.
 *
 * @internal
 */
final readonly class FarOffClock implements ClockInterface
{
    public const int SECONDS_AHEAD = 5_000_000;

    #[\Override]
    public function now(): DateTimeImmutable
    {
        return Messages::at(self::SECONDS_AHEAD);
    }
}
