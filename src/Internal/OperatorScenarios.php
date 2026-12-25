<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use Rasuvaeff\Outbox\ManageableStorageInterface;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\OutboxStatus;

/**
 * @internal
 */
final class OperatorScenarios
{
    public static function statsCountsByStatus(ManageableStorageInterface $storage): void
    {
        Check::same(self::counts($storage), [0, 0, 0, 0], 'stats() of an empty storage, [pending, processing, published, failed]');

        $claimed = Messages::saveAndClaim($storage, Messages::make(id: 'm-processing', createdAt: 5));
        $storage->save(Messages::make(id: 'm-pending-new', createdAt: 20));
        $storage->save(Messages::make(id: 'm-pending-old', createdAt: 10));
        $storage->save(Messages::make(id: 'm-failed', createdAt: 1, status: OutboxStatus::Failed, attempts: 5, lastAttemptAt: 2));

        Check::same(self::counts($storage), [2, 1, 0, 1], 'stats(), [pending, processing, published, failed]');
        Check::moment($storage->stats()->oldestPendingCreatedAt, Messages::at(10), 'stats(), oldest pending');

        $storage->markPublished($claimed);
        $kept = $storage->getById('m-processing') instanceof OutboxMessage ? 1 : 0;

        Check::same(self::counts($storage), [2, 0, $kept, 1], 'stats() after markPublished(), [pending, processing, published, failed]');
    }

    public static function findFailedLists(ManageableStorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-a', createdAt: 0, type: 'order.created', status: OutboxStatus::Failed));
        $storage->save(Messages::make(id: 'm-b', createdAt: 10, type: 'order.paid', priority: 5, status: OutboxStatus::Failed));
        $storage->save(Messages::make(id: 'm-c', createdAt: 5, type: 'order.paid', status: OutboxStatus::Failed));
        $storage->save(Messages::make(id: 'm-pending', createdAt: 1));

        Check::ids($storage->findFailed(), ['m-b', 'm-a', 'm-c'], 'findFailed()');
        Check::ids($storage->findFailed(types: ['order.paid']), ['m-b', 'm-c'], 'findFailed() with a type filter');
        Check::ids($storage->findFailed(limit: 2), ['m-b', 'm-a'], 'findFailed() with a limit');
    }

    public static function requeueReturnsFailed(ManageableStorageInterface $storage): void
    {
        $failed = Messages::make(
            id: 'm-1',
            createdAt: 3,
            priority: 2,
            aggregateId: 'order-1',
            status: OutboxStatus::Failed,
            attempts: 5,
            lastAttemptAt: 100,
        );
        $storage->save($failed);

        Check::same($storage->requeue($failed), expected: true, what: 'requeue() of a failed message');
        Check::stored($storage, $failed->withAttemptsReset(), 'getById() after requeue()');
    }

    public static function requeueLeavesOthers(ManageableStorageInterface $storage): void
    {
        $claimed = Messages::saveAndClaim($storage, Messages::make(id: 'm-claimed', createdAt: 2, attempts: 1, lastAttemptAt: 50));
        $pending = Messages::make(id: 'm-pending', createdAt: 1, attempts: 2, lastAttemptAt: 100);
        $storage->save($pending);

        Check::same($storage->requeue($pending->withStatus(OutboxStatus::Failed)), expected: false, what: 'requeue() of a pending message');
        Check::stored($storage, $pending, 'getById() after the refused requeue()');

        Check::same($storage->requeue($claimed->withStatus(OutboxStatus::Failed)), expected: false, what: 'requeue() of a claimed message');
        Check::stored($storage, $claimed, 'getById() after the refused requeue() of a claimed message');
        Check::same($storage->release($claimed), expected: true, what: 'release() after the refused requeue() of a claimed message');
        Check::same($storage->requeue(Messages::make(id: 'm-ghost')), expected: false, what: 'requeue() of a message the storage does not hold');
    }

    public static function findStaleClaimsLists(ManageableStorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-early', createdAt: 2));
        $storage->save(Messages::make(id: 'm-late', createdAt: 1));
        $storage->save(Messages::make(id: 'm-pending', createdAt: 3, type: 'order.paid'));

        Check::ids(Messages::claim($storage, limit: 1, now: Messages::at(1000)), ['m-late'], 'the first claimReady()');
        Check::ids(Messages::claim($storage, limit: 1, now: Messages::at(1060)), ['m-early'], 'the second claimReady()');

        Check::ids($storage->findStaleClaims(Messages::at(1061)), ['m-late', 'm-early'], 'findStaleClaims() after both claims');
        Check::status($storage, 'm-late', OutboxStatus::Processing, 'status after findStaleClaims()');
        Check::ids($storage->findStaleClaims(Messages::at(1001)), ['m-late'], 'findStaleClaims() after the first claim');
        Check::ids($storage->findStaleClaims(Messages::at(1000)), [], 'findStaleClaims() at the moment of the claim');
        Check::ids($storage->findStaleClaims(Messages::at(1061), limit: 1), ['m-late'], 'findStaleClaims() with a limit');
    }

    public static function releaseStaleClaimsReturnsToPending(ManageableStorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-1', createdAt: 1, attempts: 1, lastAttemptAt: 10));
        $storage->save(Messages::make(id: 'm-2', createdAt: 2));
        $storage->save(Messages::make(id: 'm-3', createdAt: 3));

        Check::ids(Messages::claim($storage, limit: 2, now: Messages::at(1000)), ['m-1', 'm-2'], 'the first claimReady()');
        Check::ids(Messages::claim($storage, limit: 1, now: Messages::at(1060)), ['m-3'], 'the second claimReady()');

        Check::same($storage->releaseStaleClaims(Messages::at(1000)), 0, 'releaseStaleClaims() at the moment of the claim');
        Check::same($storage->releaseStaleClaims(Messages::at(1001), limit: 1), 1, 'releaseStaleClaims() with limit 1');
        Check::stored($storage, Messages::make(id: 'm-1', createdAt: 1, attempts: 1, lastAttemptAt: 10), 'getById() after releaseStaleClaims()');
        Check::status($storage, 'm-2', OutboxStatus::Processing, 'status of the stale claim beyond the limit');
    }

    public static function staleWorkerIsFenced(ManageableStorageInterface $storage): void
    {
        $message = Messages::make(id: 'm-1');
        $late = Messages::saveAndClaim($storage, $message);
        $attempted = $late->withAttempt(Messages::at(1500));

        // the claim was taken at the start of the scenario's time, whatever the
        // storage's own clock shows
        Check::ids($storage->findStaleClaims(Messages::at(0)), [], 'findStaleClaims() at the moment of the claim');
        Check::ids($storage->findStaleClaims(Messages::at(1)), ['m-1'], 'findStaleClaims() a second after the claim');
        Check::same($storage->releaseStaleClaims(Messages::at(2000)), 1, 'releaseStaleClaims()');
        Check::same($storage->release($attempted), expected: false, what: 'release() after the claim was released as stale');
        Check::same($storage->markFailed($attempted), expected: false, what: 'markFailed() after the claim was released as stale');
        Check::stored($storage, $message, 'getById() after the writes of a worker whose claim was released as stale');

        Messages::claimOnly($storage, 'm-1', 'claimReady() after releaseStaleClaims()');

        Check::same($storage->release($attempted), expected: false, what: 'release() after another worker took the message over');
        Check::same($storage->markFailed($attempted), expected: false, what: 'markFailed() after another worker took the message over');

        $storage->markPublished($attempted);
        Check::published($storage, $attempted, 'getById() after markPublished() by a worker that was taken over');
    }

    public static function deleteByStatusDeletes(ManageableStorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-pending', createdAt: 5));
        $storage->save(Messages::make(id: 'm-failed-old', createdAt: 10, status: OutboxStatus::Failed));
        $storage->save(Messages::make(id: 'm-failed-new', createdAt: 20, status: OutboxStatus::Failed));

        Check::same($storage->deleteByStatus(OutboxStatus::Processing), 0, 'deleteByStatus() of a status nothing is in');
        Check::same($storage->deleteByStatus(OutboxStatus::Failed, Messages::at(10)), 0, 'deleteByStatus() older than the oldest message');
        Check::same($storage->deleteByStatus(OutboxStatus::Failed, Messages::at(20)), 1, 'deleteByStatus() older than the newest message');
        Check::ids($storage->findFailed(), ['m-failed-new'], 'findFailed() after deleteByStatus() with an age');

        Check::same($storage->deleteByStatus(OutboxStatus::Failed), 1, 'deleteByStatus() without an age');
    }

    public static function deleteByAggregateDeletes(ManageableStorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-u3-claimed', createdAt: 0, aggregateId: 'user-3'));
        Check::ids(Messages::claim($storage), ['m-u3-claimed'], 'claimReady()');
        $storage->save(Messages::make(id: 'm-u1-created', createdAt: 1, type: 'user.created', aggregateId: 'user-1'));
        $storage->save(Messages::make(id: 'm-u1-failed', createdAt: 2, type: 'user.changed', aggregateId: 'user-1', status: OutboxStatus::Failed));
        $storage->save(Messages::make(id: 'm-u2', createdAt: 3, type: 'user.created', aggregateId: 'user-2'));
        $storage->save(Messages::make(id: 'm-none', createdAt: 4, type: 'user.created'));

        Check::same($storage->deleteByAggregate([]), 0, 'deleteByAggregate() of an empty list');

        Check::same($storage->deleteByAggregate(['user-1'], ['user.created']), 1, 'deleteByAggregate() with a type filter');

        Check::same($storage->deleteByAggregate(['user-1', 'user-3']), 2, 'deleteByAggregate() of two aggregates');
    }

    public static function deleteByAggregateIsExact(ManageableStorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-other-aggregate', createdAt: 1, type: 'user.changed', aggregateId: 'User-1'));
        $storage->save(Messages::make(id: 'm-erased', createdAt: 2, type: 'user.changed', aggregateId: 'user-1'));
        $storage->save(Messages::make(id: 'm-other-type', createdAt: 3, type: 'User.Changed', aggregateId: 'user-1'));

        Check::same($storage->deleteByAggregate(['user-1'], ['user.changed']), 1, 'deleteByAggregate() of "user-1" and "user.changed" next to "User-1" and "User.Changed"');
        Check::statuses(
            $storage,
            ['m-other-aggregate', 'm-erased', 'm-other-type'],
            [OutboxStatus::Pending->value, null, OutboxStatus::Pending->value],
            'the messages after deleteByAggregate() of "user-1" and "user.changed"',
        );
    }

    public static function erasedStaysErased(ManageableStorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-release', createdAt: 1, aggregateId: 'user-1'));
        $storage->save(Messages::make(id: 'm-fail', createdAt: 2, aggregateId: 'user-1'));
        $storage->save(Messages::make(id: 'm-publish', createdAt: 3, aggregateId: 'user-1'));
        $storage->save(Messages::make(id: 'm-batch', createdAt: 4, aggregateId: 'user-1'));
        $claimed = Messages::claim($storage);
        Check::ids($claimed, ['m-release', 'm-fail', 'm-publish', 'm-batch'], 'claimReady()');

        Check::same($storage->deleteByAggregate(['user-1']), 4, 'deleteByAggregate() of claimed messages');

        Check::same($storage->release($claimed[0]->withAttempt(Messages::at(50))), expected: false, what: 'release() of an erased message');
        Check::same($storage->markFailed($claimed[1]->withAttempt(Messages::at(50))), expected: false, what: 'markFailed() of an erased message');
        $storage->markPublished($claimed[2]->withAttempt(Messages::at(50)));
        $storage->markPublishedBatch([$claimed[3]->withAttempt(Messages::at(50))]);

        foreach ($claimed as $message) {
            Check::absent($storage, $message->getId(), 'an erased message is back after a worker recorded its outcome');
        }
    }

    /**
     * @return array{int, int, int, int} pending, processing, published, failed
     */
    private static function counts(ManageableStorageInterface $storage): array
    {
        $stats = $storage->stats();

        return [$stats->pending, $stats->processing, $stats->published, $stats->failed];
    }
}
