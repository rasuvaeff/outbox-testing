<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Rasuvaeff\Outbox\DuplicateMessageException;
use Rasuvaeff\Outbox\ManageableStorageInterface;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\OutboxStats;
use Rasuvaeff\Outbox\OutboxStatus;

/**
 * A storage that follows the contract, written independently of the core's
 * `InMemoryStorage`, with one switchable defect. It proves a scenario can fail:
 * a check nothing ever trips is not a check.
 *
 * `$deletePublished` is the other policy the contract allows for an
 * acknowledged message.
 */
final class DefectiveStorage implements ManageableStorageInterface
{
    /** @var array<string, OutboxMessage> */
    private array $rows = [];

    /** @var array<string, array{token: non-empty-string, at: DateTimeImmutable}> */
    private array $claims = [];

    private int $claimCalls = 0;

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly ?Defect $defect = null,
        private readonly bool $deletePublished = false,
    ) {}

    #[\Override]
    public function save(OutboxMessage $message): void
    {
        $id = $this->is(Defect::IdsIgnoreCase) ? strtolower($message->getId()) : $message->getId();
        $stored = $this->rows[$id] ?? null;

        if ($stored !== null && $this->is(Defect::SaveKeepsFirst)) {
            return;
        }

        if ($stored?->getStatus() === OutboxStatus::Published && $this->is(Defect::SaveKeepsPublished)) {
            return;
        }

        $this->rows[$id] = new OutboxMessage(
            id: $id,
            type: $message->getType(),
            payload: $this->is(Defect::SaveTruncatesPayload) ? substr($message->getPayload(), 0, 65535) : $message->getPayload(),
            status: $message->getStatus(),
            createdAt: $message->getCreatedAt(),
            attempts: $message->getAttempts(),
            lastAttemptAt: $message->getLastAttemptAt(),
            aggregateId: $this->is(Defect::SaveDropsAggregate) ? null : $message->getAggregateId(),
            priority: $this->is(Defect::SaveClampsPriority) ? max(0, $message->getPriority()) : $message->getPriority(),
        );

        if (!$this->is(Defect::SaveKeepsClaim)) {
            unset($this->claims[$id]);
        } elseif (isset($this->claims[$id])) {
            $this->rows[$id] = $this->rows[$id]->withStatus(OutboxStatus::Processing);
        }
    }

    #[\Override]
    public function saveBatch(array $messages): void
    {
        if ($messages === [] && $this->is(Defect::SaveBatchRejectsEmpty)) {
            throw new \LogicException('INSERT INTO outbox VALUES: syntax error');
        }

        $ids = [];

        foreach ($messages as $message) {
            $id = $message->getId();
            $stored = isset($this->rows[$this->is(Defect::IdsIgnoreCase) ? strtolower($id) : $id]) && !$this->is(Defect::SaveBatchReplacesStored);
            $repeated = isset($ids[$id]) && !$this->is(Defect::SaveBatchKeepsLastOfRepeated);

            if ($stored || $repeated) {
                if ($stored && $this->is(Defect::SaveBatchReplacesThenThrows)) {
                    $this->save($message);
                }

                if ($this->is(Defect::SaveBatchThrowsDriverError)) {
                    throw new \RuntimeException('SQLSTATE[23000]: Integrity constraint violation');
                }

                throw new DuplicateMessageException($id);
            }

            $ids[$id] = true;

            if ($this->is(Defect::SaveBatchRecordsBeforeChecking)) {
                $this->save($message);
            }
        }

        if ($this->is(Defect::SaveBatchRecordsBeforeChecking)) {
            return;
        }

        foreach ($messages as $message) {
            $this->save($message);

            if ($this->is(Defect::SaveBatchRecordsFirstOnly)) {
                return;
            }
        }
    }

    #[\Override]
    public function findPending(array $types = [], int $limit = 1000): array
    {
        return $this->find(OutboxStatus::Pending, $types, $limit);
    }

    #[\Override]
    public function findFailed(array $types = [], int $limit = 1000): array
    {
        return $this->find(OutboxStatus::Failed, $types, $limit);
    }

    #[\Override]
    public function claimReady(
        DateTimeImmutable $now,
        array $readyThresholds,
        int $maxAttempts,
        array $types = [],
        int $limit = 1000,
    ): array {
        $this->claimCalls++;
        $token = $this->is(Defect::ClaimReusesToken) ? 'claim' : 'claim-' . $this->claimCalls;
        $claimed = [];

        foreach ($this->ordered($this->is(Defect::ClaimIgnoresPriority), $this->is(Defect::ClaimNewestFirst)) as $row) {
            if (\count($claimed) >= $limit && !$this->is(Defect::ClaimIgnoresLimit)) {
                break;
            }

            if (!$this->isClaimable($row->getStatus())) {
                continue;
            }

            if ($types !== [] && !$this->among($row->getType(), $types, Defect::ClaimTypesIgnoreCase) && !$this->is(Defect::ClaimIgnoresTypes)) {
                continue;
            }

            if (!$this->isReady($row, $readyThresholds, $maxAttempts)) {
                continue;
            }

            $processing = $row->withStatus(OutboxStatus::Processing);

            if (!$this->is(Defect::ClaimLeavesPending)) {
                $this->rows[$row->getId()] = $processing;
            }

            $this->claims[$row->getId()] = ['token' => $token, 'at' => $this->is(Defect::ClaimStampedByOwnClock) ? $this->clock->now() : $now];
            $copy = $this->is(Defect::ClaimHandsOutPendingCopy) ? $row : $processing;
            $claimed[] = $this->is(Defect::ClaimWithoutToken) ? $copy : $copy->withClaimToken($token);
        }

        return $claimed;
    }

    #[\Override]
    public function release(OutboxMessage $message): bool
    {
        $id = $message->getId();
        $stored = $this->rows[$id] ?? null;

        if ($stored === null) {
            $allowed = $this->is(Defect::ReleaseInserts);
        } elseif ($this->is(Defect::ReleaseRefuses)) {
            $allowed = false;
        } elseif ($stored->getStatus() !== OutboxStatus::Processing) {
            $allowed = ($this->is(Defect::ReleaseUnclaimed) && $stored->getStatus() === OutboxStatus::Pending)
                || ($this->is(Defect::ReleasePublished) && $stored->getStatus() === OutboxStatus::Published);
        } else {
            $allowed = $this->holdsClaim($message) || $this->is(Defect::ReleaseUnfenced);
        }

        if (!$allowed && !$this->is(Defect::ReleaseRefusedStillWrites)) {
            return false;
        }

        $source = $this->is(Defect::ReleaseDropsAttempts) && $stored !== null ? $stored : $message;
        if ($allowed && $this->is(Defect::ReleaseSettlesWholeClaim)) {
            $this->settleWholeClaim($message, OutboxStatus::Pending);
        }

        $this->rows[$id] = $source->withStatus(OutboxStatus::Pending)->withClaimToken(null);
        unset($this->claims[$id]);

        return $allowed;
    }

    #[\Override]
    public function markPublished(OutboxMessage $message): void
    {
        $id = $message->getId();
        $stored = $this->rows[$id] ?? null;

        if ($stored === null && !$this->is(Defect::MarkPublishedInserts)) {
            return;
        }

        if ($stored !== null && $this->is(Defect::MarkPublishedFenced) && !$this->holdsClaim($message)) {
            return;
        }

        if ($this->is(Defect::MarkPublishedSettlesWholeClaim)) {
            $this->settleWholeClaim($message, OutboxStatus::Published);
        }

        $this->publish($this->is(Defect::MarkPublishedDropsAttempts) && $stored !== null ? $stored : $message);
    }

    #[\Override]
    public function markPublishedBatch(array $messages): void
    {
        if ($messages === [] && $this->is(Defect::MarkPublishedBatchIgnoresEmpty)) {
            foreach ($this->rows as $row) {
                if ($row->getStatus() === OutboxStatus::Processing) {
                    $this->publish($row);
                }
            }

            return;
        }

        $first = $messages[0] ?? null;

        foreach ($messages as $message) {
            if (!isset($this->rows[$message->getId()]) && !$this->is(Defect::MarkPublishedBatchInserts)) {
                continue;
            }

            if ($first !== null && $this->is(Defect::MarkPublishedBatchSharesAttempts)) {
                $lastAttemptAt = $first->getLastAttemptAt();
                $message = new OutboxMessage(
                    id: $message->getId(),
                    type: $message->getType(),
                    payload: $message->getPayload(),
                    status: $message->getStatus(),
                    createdAt: $message->getCreatedAt(),
                    attempts: $first->getAttempts(),
                    lastAttemptAt: $lastAttemptAt,
                    aggregateId: $message->getAggregateId(),
                    priority: $message->getPriority(),
                );
            }

            $this->publish($message);
        }
    }

    #[\Override]
    public function markFailed(OutboxMessage $message): bool
    {
        $id = $message->getId();
        $stored = $this->rows[$id] ?? null;

        if ($stored === null) {
            $allowed = $this->is(Defect::MarkFailedInserts);
        } elseif ($this->is(Defect::MarkFailedRefuses)) {
            $allowed = false;
        } elseif ($this->is(Defect::MarkFailedAnyStatus)) {
            $allowed = true;
        } else {
            $status = $stored->getStatus();
            $allowed = $message->getClaimToken() === null
                ? $status === OutboxStatus::Pending || $status === OutboxStatus::Processing || $this->is(Defect::MarkFailedTokenlessAnyStatus)
                : $status === OutboxStatus::Processing && ($this->holdsClaim($message) || $this->is(Defect::MarkFailedUnfenced));
        }

        if (!$allowed && !$this->is(Defect::MarkFailedRefusedStillWrites)) {
            return false;
        }

        $source = $this->is(Defect::MarkFailedDropsAttempts) && $stored !== null ? $stored : $message;
        if ($allowed && $this->is(Defect::MarkFailedSettlesWholeClaim)) {
            $this->settleWholeClaim($message, OutboxStatus::Failed);
        }

        if ($allowed && $message->getClaimToken() === null && $this->is(Defect::MarkFailedTokenlessFailsEveryPending)) {
            foreach ($this->rows as $otherId => $row) {
                if ($row->getStatus() === OutboxStatus::Pending) {
                    $this->rows[$otherId] = $row->withStatus(OutboxStatus::Failed);
                }
            }
        }

        $this->rows[$id] = $source->withStatus(OutboxStatus::Failed)->withClaimToken(null);
        unset($this->claims[$id]);

        return $allowed;
    }

    #[\Override]
    public function getById(string $id): ?OutboxMessage
    {
        $row = $this->rows[$this->is(Defect::IdsIgnoreCase) ? strtolower($id) : $id] ?? null;

        return $row === null ? null : $this->read($row);
    }

    #[\Override]
    public function stats(): OutboxStats
    {
        $counts = ['pending' => 0, 'processing' => 0, 'published' => 0, 'failed' => 0];
        $oldest = null;

        foreach ($this->rows as $row) {
            $status = $row->getStatus();

            if ($status === OutboxStatus::Processing && $this->is(Defect::StatsCountsProcessingAsPending)) {
                $status = OutboxStatus::Pending;
            }

            $counts[$status->value]++;

            if (($status === OutboxStatus::Pending || $this->is(Defect::StatsOldestOfAll))
                && ($oldest === null || $row->getCreatedAt() < $oldest)
            ) {
                $oldest = $row->getCreatedAt();
            }
        }

        return new OutboxStats(
            pending: $counts['pending'],
            processing: $counts['processing'],
            published: $this->is(Defect::StatsHidesPublished) ? 0 : $counts['published'],
            failed: $this->is(Defect::StatsFailedPhantom) ? $counts['failed'] + 1 : $counts['failed'],
            oldestPendingCreatedAt: $counts['pending'] === 0 ? null : $oldest,
        );
    }

    #[\Override]
    public function requeue(OutboxMessage $message): bool
    {
        $id = $message->getId();
        $stored = $this->rows[$id] ?? null;

        if ($stored === null) {
            if (!$this->is(Defect::RequeueInserts)) {
                return false;
            }

            $stored = $message->withStatus(OutboxStatus::Failed);
        }

        $allowed = $stored->getStatus() === OutboxStatus::Failed
            || $this->is(Defect::RequeueAnyStatus)
            || ($this->is(Defect::RequeueTakesProcessing) && $stored->getStatus() === OutboxStatus::Processing);

        if (!$allowed && !$this->is(Defect::RequeueRefusedStillWrites)) {
            return false;
        }

        $this->rows[$id] = $this->is(Defect::RequeueKeepsAttempts)
            ? $stored->withStatus(OutboxStatus::Pending)
            : $stored->withAttemptsReset();
        unset($this->claims[$id]);

        return $allowed;
    }

    #[\Override]
    public function findStaleClaims(DateTimeImmutable $claimedBefore, int $limit = 1000): array
    {
        $stale = [];

        foreach ($this->ordered() as $row) {
            if (\count($stale) >= $limit && !$this->is(Defect::StaleIgnoresLimit)) {
                break;
            }

            if ($row->getStatus() !== OutboxStatus::Processing) {
                continue;
            }

            $claimedAt = $this->claims[$row->getId()]['at'] ?? null;

            if ($claimedAt === null
                || $claimedAt < $claimedBefore
                || ($claimedAt == $claimedBefore && $this->is(Defect::StaleInclusive))
                || $this->is(Defect::StaleIgnoresThreshold)
            ) {
                $stale[] = $row;
            }
        }

        if ($this->is(Defect::StaleNeverFinds)) {
            return [];
        }

        if ($this->is(Defect::FindStaleReleases)) {
            foreach ($stale as $row) {
                $this->rows[$row->getId()] = $row->withStatus(OutboxStatus::Pending);
            }
        }

        return $stale;
    }

    #[\Override]
    public function releaseStaleClaims(DateTimeImmutable $claimedBefore, int $limit = 1000): int
    {
        $released = 0;

        foreach ($this->findStaleClaims($claimedBefore, $limit) as $row) {
            $pending = $row->withStatus(OutboxStatus::Pending);
            $this->rows[$row->getId()] = $this->is(Defect::ReleaseStaleSpendsAttempt)
                ? $pending->withAttempt($this->clock->now())
                : $pending;

            unset($this->claims[$row->getId()]);

            $released++;
        }

        if ($released > 0 && $this->is(Defect::ReleaseStaleReleasesAll)) {
            foreach ($this->rows as $id => $row) {
                if ($row->getStatus() === OutboxStatus::Processing) {
                    $this->rows[$id] = $row->withStatus(OutboxStatus::Pending);
                    unset($this->claims[$id]);
                }
            }
        }

        return $released;
    }

    #[\Override]
    public function deleteByStatus(OutboxStatus $status, ?DateTimeImmutable $olderThan = null): int
    {
        $deleted = 0;

        foreach ($this->rows as $id => $row) {
            if ($row->getStatus() !== $status && !$this->is(Defect::DeleteByStatusIgnoresStatus)) {
                continue;
            }

            $oldEnough = !$olderThan instanceof \DateTimeImmutable
                || $this->is(Defect::DeleteByStatusIgnoresAge)
                || $row->getCreatedAt() < $olderThan
                || ($row->getCreatedAt() == $olderThan && $this->is(Defect::DeleteByStatusInclusive));

            if ($oldEnough) {
                unset($this->rows[$id], $this->claims[$id]);
                $deleted++;
            }
        }

        return $deleted;
    }

    #[\Override]
    public function deleteByAggregate(array $aggregateIds, array $types = []): int
    {
        $deleted = 0;

        foreach ($this->rows as $id => $row) {
            $ofAggregate = $this->among($row->getAggregateId(), $aggregateIds, Defect::DeleteByAggregateIgnoresCase)
                || ($aggregateIds === [] && $this->is(Defect::DeleteByAggregateEmptyDeletesAll));
            $ofType = $types === [] || $this->among($row->getType(), $types, Defect::DeleteByAggregateTypesIgnoreCase) || $this->is(Defect::DeleteByAggregateIgnoresTypes);
            $kept = $row->getStatus() === OutboxStatus::Processing && $this->is(Defect::DeleteByAggregateKeepsClaimed);

            if ($ofAggregate && $ofType && !$kept) {
                if (!$this->is(Defect::DeleteByAggregateCountsOnly)) {
                    unset($this->rows[$id], $this->claims[$id]);
                }

                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * `WHERE claimed_by = :token` without the id: every row of the claim.
     */
    private function settleWholeClaim(OutboxMessage $message, OutboxStatus $status): void
    {
        $token = $message->getClaimToken();

        foreach ($this->claims as $id => $claim) {
            if ($claim['token'] === $token && isset($this->rows[$id])) {
                $this->rows[$id] = $this->rows[$id]->withStatus($status);
                unset($this->claims[$id]);
            }
        }
    }

    private function read(OutboxMessage $row): OutboxMessage
    {
        if (!$this->is(Defect::ReadExposesToken)) {
            return $row;
        }

        return $row->withClaimToken($this->claims[$row->getId()]['token'] ?? 'none');
    }

    private function isClaimable(OutboxStatus $status): bool
    {
        return match ($status) {
            OutboxStatus::Pending => true,
            OutboxStatus::Processing => $this->is(Defect::ClaimTakesProcessing),
            OutboxStatus::Published => $this->is(Defect::ClaimTakesPublished),
            OutboxStatus::Failed => $this->is(Defect::ClaimTakesFailed),
        };
    }

    private function is(Defect $defect): bool
    {
        return $this->defect === $defect;
    }

    private function publish(OutboxMessage $message): void
    {
        $id = $message->getId();
        unset($this->claims[$id]);

        if ($this->deletePublished) {
            unset($this->rows[$id]);

            return;
        }

        $this->rows[$id] = $message->withStatus(OutboxStatus::Published)->withClaimToken(null);
    }

    private function holdsClaim(OutboxMessage $message): bool
    {
        $token = $message->getClaimToken();

        return $token === null || ($this->claims[$message->getId()]['token'] ?? null) === $token;
    }

    /**
     * @param array<int, DateTimeImmutable> $readyThresholds
     */
    private function isReady(OutboxMessage $row, array $readyThresholds, int $maxAttempts): bool
    {
        $lastAttemptAt = $row->getLastAttemptAt();

        if (!$lastAttemptAt instanceof \DateTimeImmutable || $this->is(Defect::ClaimIgnoresBackoff)) {
            return true;
        }

        if ($row->getAttempts() >= $maxAttempts && !$this->is(Defect::ClaimSkipsExhausted)) {
            return true;
        }

        if ($readyThresholds === []) {
            return !$this->is(Defect::ClaimEmptyMapHoldsBack);
        }

        if (!$this->is(Defect::ClaimReadsMapByPosition)) {
            ksort($readyThresholds);
        }

        $threshold = $this->is(Defect::ClaimBelowLowestKeyIsReady) ? null : reset($readyThresholds);

        if ($this->is(Defect::ClaimKeysAreExactCounts) && !isset($readyThresholds[$row->getAttempts()])) {
            // no entry for this very count: held back until one appears
            return false;
        }

        foreach ($readyThresholds as $count => $candidate) {
            if ($count <= $row->getAttempts() || $this->is(Defect::ClaimTakesTheLastThreshold)) {
                $threshold = $candidate;
            }

            if ($this->is(Defect::ClaimTakesTheFirstThreshold)) {
                break;
            }
        }

        if (!$threshold instanceof \DateTimeImmutable) {
            return true;
        }

        return $this->is(Defect::ClaimBackoffExclusive) ? $lastAttemptAt < $threshold : $lastAttemptAt <= $threshold;
    }

    /**
     * @param list<string> $types
     *
     * @return list<OutboxMessage>
     */
    private function find(OutboxStatus $status, array $types, int $limit): array
    {
        $found = [];

        foreach ($this->ordered($this->is(Defect::FindIgnoresPriority)) as $row) {
            if (\count($found) >= $limit && !$this->is(Defect::FindIgnoresLimit)) {
                break;
            }

            if ($row->getStatus() !== $status && !$this->is(Defect::FindIgnoresStatus)) {
                continue;
            }

            if ($types !== [] && !$this->among($row->getType(), $types, Defect::FindTypesIgnoreCase) && !$this->is(Defect::FindIgnoresTypes)) {
                continue;
            }

            $found[] = $this->read($row);

            if ($this->is(Defect::FindClaims)) {
                $this->rows[$row->getId()] = $row->withStatus(OutboxStatus::Processing);
            }
        }

        return $found;
    }

    /**
     * @return list<OutboxMessage>
     */
    private function ordered(bool $ignorePriority = false, bool $newestFirst = false): array
    {
        $rows = array_values($this->rows);
        usort($rows, static function (OutboxMessage $a, OutboxMessage $b) use ($ignorePriority, $newestFirst): int {
            $byPriority = $ignorePriority ? 0 : $b->getPriority() <=> $a->getPriority();
            $byAge = $newestFirst ? $b->getCreatedAt() <=> $a->getCreatedAt() : $a->getCreatedAt() <=> $b->getCreatedAt();

            return $byPriority !== 0 ? $byPriority : $byAge;
        });

        return $rows;
    }

    /**
     * Whether the value is one of the given ones: exactly, or regardless of
     * case with the defect.
     *
     * @param list<string> $values
     */
    private function among(?string $value, array $values, Defect $ignoringCase): bool
    {
        if ($value !== null && $this->is($ignoringCase)) {
            return \in_array(strtolower($value), array_map(strtolower(...), $values), strict: true);
        }

        return \in_array($value, $values, strict: true);
    }
}
