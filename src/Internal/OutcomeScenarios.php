<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use Rasuvaeff\Outbox\OutboxStatus;
use Rasuvaeff\Outbox\StorageInterface;

/**
 * @internal
 */
final class OutcomeScenarios
{
    public static function releaseReturnsToPending(StorageInterface $storage): void
    {
        $claimed = Messages::saveAndClaim($storage, Messages::make(id: 'm-1'));
        $attempted = $claimed->withAttempt(Messages::at(50));

        Check::same($storage->release($attempted), expected: true, what: 'release() of a claimed message');
        Check::stored($storage, $attempted->withStatus(OutboxStatus::Pending), 'getById() after release()');

        $early = $storage->claimReady(now: Messages::at(49), readyThresholds: [1 => Messages::at(49)], maxAttempts: Messages::MAX_ATTEMPTS);
        Check::ids($early, [], 'claimReady() inside the backoff of a released message');

        $again = $storage->claimReady(now: Messages::at(50), readyThresholds: [1 => Messages::at(50)], maxAttempts: Messages::MAX_ATTEMPTS);
        Check::ids($again, ['m-1'], 'claimReady() after the backoff of a released message');
        Check::same($again[0]->getClaimToken() === $claimed->getClaimToken(), expected: false, what: 'a released message is claimed again under the old claim token');
        Check::same($storage->release($attempted), expected: false, what: 'release() under the claim token of the previous claim');
    }

    public static function markFailedRecordsFailure(StorageInterface $storage): void
    {
        $claimed = Messages::saveAndClaim($storage, Messages::make(id: 'm-1'));
        $attempted = $claimed->withAttempt(Messages::at(50));

        Check::same($storage->markFailed($attempted), expected: true, what: 'markFailed() of a claimed message');
        Check::stored($storage, $attempted->withStatus(OutboxStatus::Failed), 'getById() after markFailed()');
        Check::ids(Messages::claim($storage), [], 'claimReady() after markFailed()');
    }

    public static function markPublishedAcknowledges(StorageInterface $storage): void
    {
        $claimed = Messages::saveAndClaim($storage, Messages::make(id: 'm-1'));
        $attempted = $claimed->withAttempt(Messages::at(50));

        $storage->markPublished($attempted);

        Check::published($storage, $attempted, 'getById() after markPublished()');
        Check::ids(Messages::claim($storage), [], 'claimReady() after markPublished()');
        Check::ids($storage->findPending(), [], 'findPending() after markPublished()');
    }

    public static function markFailedWithoutToken(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-pending'));
        $storage->save(Messages::make(id: 'm-failed', createdAt: 1, status: OutboxStatus::Failed, attempts: 3, lastAttemptAt: 9));
        $pending = Messages::make(id: 'm-pending', attempts: 1, lastAttemptAt: 50);

        Check::same($storage->markFailed($pending), expected: true, what: 'markFailed() of a pending message read without a claim');
        Check::stored($storage, $pending->withStatus(OutboxStatus::Failed), 'getById() after markFailed() without a claim');

        $failed = Messages::make(id: 'm-failed', createdAt: 1, status: OutboxStatus::Failed, attempts: 3, lastAttemptAt: 9);
        $refused = $storage->markFailed(Messages::make(id: 'm-failed', createdAt: 1, attempts: 4, lastAttemptAt: 60));
        Check::same($refused, expected: false, what: 'markFailed() of a message that is already failed');
        Check::stored($storage, $failed, 'getById() after the refused markFailed()');
    }

    public static function releaseNeedsClaim(StorageInterface $storage): void
    {
        $pending = Messages::make(id: 'm-pending');
        $storage->save($pending);

        $refused = $storage->release(Messages::make(id: 'm-pending', attempts: 1, lastAttemptAt: 50));
        Check::same($refused, expected: false, what: 'release() of a message nobody claimed');
        Check::stored($storage, $pending, 'getById() after the refused release()');
    }

    public static function neverCreates(StorageInterface $storage): void
    {
        $ghost = Messages::make(id: 'm-ghost', status: OutboxStatus::Processing, attempts: 1, lastAttemptAt: 50);

        Check::same($storage->release($ghost), expected: false, what: 'release() of a message the storage does not hold');
        Check::absent($storage, 'm-ghost', 'getById() after release() of a missing message');

        Check::same($storage->markFailed($ghost), expected: false, what: 'markFailed() of a message the storage does not hold');
        Check::absent($storage, 'm-ghost', 'getById() after markFailed() of a missing message');

        $storage->markPublished($ghost);
        Check::absent($storage, 'm-ghost', 'getById() after markPublished() of a missing message');

        $storage->markPublishedBatch([$ghost]);
        Check::absent($storage, 'm-ghost', 'getById() after markPublishedBatch() of a missing message');
    }

    /**
     * Every outcome names one message. A backend whose `WHERE` matches on the
     * claim token or on the status alone settles the whole batch with the
     * first outcome.
     */
    public static function outcomeTouchesOnlyItsMessage(StorageInterface $storage): void
    {
        $ids = ['m-release', 'm-fail', 'm-publish', 'm-held', 'm-unclaimed-fail', 'm-unclaimed'];
        $storage->save(Messages::make(id: 'm-release', createdAt: 1));
        $storage->save(Messages::make(id: 'm-fail', createdAt: 2));
        $storage->save(Messages::make(id: 'm-publish', createdAt: 3));
        $storage->save(Messages::make(id: 'm-held', createdAt: 4));
        $claimed = Messages::claim($storage);
        Check::ids($claimed, ['m-release', 'm-fail', 'm-publish', 'm-held'], 'claimReady()');
        $storage->save(Messages::make(id: 'm-unclaimed-fail', createdAt: 5));
        $storage->save(Messages::make(id: 'm-unclaimed', createdAt: 6));

        $storage->release($claimed[0]);
        Check::statuses($storage, $ids, ['pending', 'processing', 'processing', 'processing', 'pending', 'pending'], 'statuses after release() of one claimed message');

        $storage->markFailed($claimed[1]);
        Check::statuses($storage, $ids, ['pending', 'failed', 'processing', 'processing', 'pending', 'pending'], 'statuses after markFailed() of one claimed message');

        $storage->markFailed(Messages::make(id: 'm-unclaimed-fail', createdAt: 5));
        Check::statuses($storage, $ids, ['pending', 'failed', 'processing', 'processing', 'failed', 'pending'], 'statuses after markFailed() of one message without a claim');

        $storage->markPublished($claimed[2]);
        Check::statuses($storage, ['m-release', 'm-fail', 'm-held', 'm-unclaimed-fail', 'm-unclaimed'], ['pending', 'failed', 'processing', 'failed', 'pending'], 'statuses of the other messages after markPublished() of one');
    }

    public static function markPublishedBatchAcknowledgesEvery(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-1', createdAt: 1));
        $storage->save(Messages::make(id: 'm-2', createdAt: 2));
        $storage->save(Messages::make(id: 'm-3', createdAt: 3));
        $storage->save(Messages::make(id: 'm-other', createdAt: 4, type: 'order.paid'));
        $claimed = $storage->claimReady(
            now: Messages::at(100),
            readyThresholds: [],
            maxAttempts: Messages::MAX_ATTEMPTS,
            types: ['order.created'],
        );
        Check::ids($claimed, ['m-1', 'm-2', 'm-3'], 'claimReady()');

        $storage->markPublishedBatch([]);
        Check::status($storage, 'm-1', OutboxStatus::Processing, 'status after markPublishedBatch() of an empty list');

        $batch = [
            $claimed[0]->withAttempt(Messages::at(10)),
            $claimed[1]->withAttempt(Messages::at(10))->withAttempt(Messages::at(20)),
            $claimed[2],
        ];
        $storage->markPublishedBatch($batch);

        foreach ($batch as $message) {
            Check::published($storage, $message, 'getById() after markPublishedBatch()');
        }

        Check::ids(Messages::claim($storage), ['m-other'], 'claimReady() after markPublishedBatch()');
    }
}
