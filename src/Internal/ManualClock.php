<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The clock a scenario hands to the storage under test and moves by hand.
 *
 * @internal
 */
final class ManualClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = Messages::at(0);
    }

    #[\Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(DateTimeImmutable $now): void
    {
        $this->now = $now;
    }
}
