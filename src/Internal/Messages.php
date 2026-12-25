<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\OutboxStatus;
use Rasuvaeff\Outbox\StorageInterface;

/**
 * Fixtures of the scenarios. Every moment is a whole second in UTC, so a
 * backend that stores seconds reads back exactly what was written.
 *
 * @internal
 */
final class Messages
{
    public const int MAX_ATTEMPTS = 5;

    public static function at(int $seconds): DateTimeImmutable
    {
        return (new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC')))
            ->modify(sprintf('%+d seconds', $seconds));
    }

    public static function make(
        string $id,
        int $createdAt = 0,
        string $type = 'order.created',
        int $priority = 0,
        ?string $aggregateId = null,
        OutboxStatus $status = OutboxStatus::Pending,
        int $attempts = 0,
        ?int $lastAttemptAt = null,
        string $payload = '{}',
    ): OutboxMessage {
        return new OutboxMessage(
            id: $id,
            type: $type,
            payload: $payload,
            status: $status,
            createdAt: self::at($createdAt),
            attempts: $attempts,
            lastAttemptAt: $lastAttemptAt === null ? null : self::at($lastAttemptAt),
            aggregateId: $aggregateId,
            priority: $priority,
        );
    }

    /**
     * Claims whatever is `Pending`, backoff or not: with no thresholds nothing
     * is held back.
     *
     * @param ?DateTimeImmutable $now the moment of the claim, the start of the
     *                                scenario's time by default; matters only
     *                                to the scenarios about stale claims
     *
     * @return list<OutboxMessage>
     */
    public static function claim(
        StorageInterface $storage,
        int $limit = 1000,
        ?DateTimeImmutable $now = null,
    ): array {
        return $storage->claimReady(
            now: $now ?? self::at(0),
            readyThresholds: [],
            maxAttempts: self::MAX_ATTEMPTS,
            limit: $limit,
        );
    }

    /**
     * Saves the message and claims it; the storage must hold nothing else
     * that is `Pending`.
     */
    public static function saveAndClaim(StorageInterface $storage, OutboxMessage $message): OutboxMessage
    {
        $storage->save($message);

        return self::claimOnly($storage, $message->getId(), 'claimReady() after save()');
    }

    /**
     * Claims everything and expects exactly the one message.
     */
    public static function claimOnly(StorageInterface $storage, string $id, string $what): OutboxMessage
    {
        $claimed = self::claim($storage);
        Check::ids($claimed, [$id], $what);

        return $claimed[0];
    }
}
