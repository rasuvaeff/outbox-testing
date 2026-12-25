<?php

declare(strict_types=1);

/**
 * Runs the contract against the core's InMemoryStorage, then against a storage
 * with a defect, and prints what the scenarios report.
 *
 * Run: php examples/custom-storage.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Psr\Clock\ClockInterface;
use Rasuvaeff\Outbox\InMemoryStorage;
use Rasuvaeff\Outbox\ManageableStorageInterface;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\OutboxStats;
use Rasuvaeff\Outbox\OutboxStatus;
use Rasuvaeff\OutboxTesting\ContractViolationException;
use Rasuvaeff\OutboxTesting\StorageContract;

/**
 * Delegates to InMemoryStorage, except that a worker's release() goes through
 * save() — the upsert a storage written before claim tokens would use.
 */
final class UpsertingStorage implements ManageableStorageInterface
{
    private InMemoryStorage $inner;

    public function __construct()
    {
        $this->inner = new InMemoryStorage();
    }

    public function release(OutboxMessage $message): bool
    {
        $this->inner->save($message->withStatus(OutboxStatus::Pending));

        return true;
    }

    public function save(OutboxMessage $message): void
    {
        $this->inner->save($message);
    }

    public function saveBatch(array $messages): void
    {
        $this->inner->saveBatch($messages);
    }

    public function findPending(array $types = [], int $limit = 1000): array
    {
        return $this->inner->findPending($types, $limit);
    }

    public function claimReady(DateTimeImmutable $now, array $readyThresholds, int $maxAttempts, array $types = [], int $limit = 1000): array
    {
        return $this->inner->claimReady($now, $readyThresholds, $maxAttempts, $types, $limit);
    }

    public function markPublished(OutboxMessage $message): void
    {
        $this->inner->markPublished($message);
    }

    public function markPublishedBatch(array $messages): void
    {
        $this->inner->markPublishedBatch($messages);
    }

    public function markFailed(OutboxMessage $message): bool
    {
        return $this->inner->markFailed($message);
    }

    public function getById(string $id): ?OutboxMessage
    {
        return $this->inner->getById($id);
    }

    public function stats(): OutboxStats
    {
        return $this->inner->stats();
    }

    public function findFailed(array $types = [], int $limit = 1000): array
    {
        return $this->inner->findFailed($types, $limit);
    }

    public function requeue(OutboxMessage $message): bool
    {
        return $this->inner->requeue($message);
    }

    public function findStaleClaims(DateTimeImmutable $claimedBefore, int $limit = 1000): array
    {
        return $this->inner->findStaleClaims($claimedBefore, $limit);
    }

    public function releaseStaleClaims(DateTimeImmutable $claimedBefore, int $limit = 1000): int
    {
        return $this->inner->releaseStaleClaims($claimedBefore, $limit);
    }

    public function deleteByStatus(OutboxStatus $status, ?DateTimeImmutable $olderThan = null): int
    {
        return $this->inner->deleteByStatus($status, $olderThan);
    }

    public function deleteByAggregate(array $aggregateIds, array $types = []): int
    {
        return $this->inner->deleteByAggregate($aggregateIds, $types);
    }
}

/**
 * @param Closure(ClockInterface): ManageableStorageInterface $factory
 */
$run = static function (string $title, Closure $factory): void {
    $scenarios = [...StorageContract::scenarios(), ...StorageContract::manageableScenarios()];
    $failed = 0;

    echo $title, "\n";

    foreach ($scenarios as $name => $scenario) {
        try {
            $scenario->run($factory);
        } catch (ContractViolationException $e) {
            $failed++;
            echo "  FAIL {$name}\n       {$e->getMessage()}\n";
        }
    }

    printf("  %d of %d scenarios passed\n\n", count($scenarios) - $failed, count($scenarios));
};

// neither storage has a clock of its own: the claim time comes with claimReady()
$run('InMemoryStorage', static fn(ClockInterface $clock): ManageableStorageInterface => new InMemoryStorage());
$run('A storage whose release() is an upsert', static fn(ClockInterface $clock): ManageableStorageInterface => new UpsertingStorage());
