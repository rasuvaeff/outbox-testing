<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting;

use Closure;
use Psr\Clock\ClockInterface;
use Rasuvaeff\Outbox\ManageableStorageInterface;
use Rasuvaeff\OutboxTesting\Internal\FarOffClock;

/**
 * One named check of {@see ManageableStorageInterface}.
 *
 * @api
 */
final readonly class ManageableStorageScenario
{
    /**
     * @param non-empty-string $name
     * @param Closure(ManageableStorageInterface): void $steps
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
     * The storage must be empty. Give it the clock if its constructor takes
     * one: the scenario sets that clock far off on purpose, because the age of
     * a claim is counted from the moment passed to `claimReady()` — a storage
     * that stamps claims with a clock of its own fails the stale-claim
     * scenarios. A storage without a clock ignores the argument.
     *
     * @param Closure(ClockInterface): ManageableStorageInterface $factory
     *
     * @throws ContractViolationException when the storage breaks the contract
     */
    public function run(Closure $factory): void
    {
        ($this->steps)($factory(new FarOffClock()));
    }
}
