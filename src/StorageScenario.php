<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting;

use Closure;
use Psr\Clock\ClockInterface;
use Rasuvaeff\Outbox\StorageInterface;
use Rasuvaeff\OutboxTesting\Internal\ManualClock;

/**
 * One named check of {@see StorageInterface}.
 *
 * @api
 */
final readonly class StorageScenario
{
    /**
     * @param non-empty-string $name
     * @param Closure(StorageInterface, ManualClock): void $steps
     *
     * @internal build scenarios through {@see StorageContract}
     */
    public function __construct(
        public string $name,
        private Closure $steps,
    ) {}

    /**
     * Runs the scenario against a storage the factory builds for it.
     *
     * The storage must be empty and must read the time from the given clock:
     * the scenario moves that clock by hand.
     *
     * @param Closure(ClockInterface): StorageInterface $factory
     *
     * @throws ContractViolationException when the storage breaks the contract
     */
    public function run(Closure $factory): void
    {
        $clock = new ManualClock();

        ($this->steps)($factory($clock), $clock);
    }
}
