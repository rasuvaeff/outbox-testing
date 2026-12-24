<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\StorageInterface;

/**
 * A worker whose claim is gone by the time it records the outcome. The claim
 * is lost here the way an application loses it for a worker: the message is
 * recorded again and another worker claims it.
 *
 * @internal
 */
final class LateWorkerScenarios
{
    public static function releaseIsFenced(StorageInterface $storage): void
    {
        [$late, $current] = self::takeOver($storage);

        Check::same($storage->release($late->withAttempt(Messages::at(50))), expected: false, what: 'release() under a lost claim');
        Check::stored($storage, $current, 'getById() after release() under a lost claim');
        Check::same($storage->release($current), expected: true, what: 'release() by the worker that holds the claim');
    }

    public static function markFailedIsFenced(StorageInterface $storage): void
    {
        [$late, $current] = self::takeOver($storage);

        Check::same($storage->markFailed($late->withAttempt(Messages::at(50))), expected: false, what: 'markFailed() under a lost claim');
        Check::stored($storage, $current, 'getById() after markFailed() under a lost claim');
        Check::same($storage->markFailed($current), expected: true, what: 'markFailed() by the worker that holds the claim');
    }

    public static function markPublishedIsNotFenced(StorageInterface $storage): void
    {
        [$late] = self::takeOver($storage);
        $attempted = $late->withAttempt(Messages::at(50));

        $storage->markPublished($attempted);

        Check::published($storage, $attempted, 'getById() after markPublished() under a lost claim');
    }

    public static function publishedStaysPublished(StorageInterface $storage): void
    {
        $claimed = Messages::saveAndClaim($storage, Messages::make(id: 'm-1'));
        $attempted = $claimed->withAttempt(Messages::at(50));
        $storage->markPublished($attempted);

        Check::same($storage->markFailed($attempted), expected: false, what: 'markFailed() of a published message');
        Check::same($storage->release($attempted), expected: false, what: 'release() of a published message');
        Check::same($storage->markFailed($attempted->withClaimToken(null)), expected: false, what: 'markFailed() of a published message without a claim');
        Check::published($storage, $attempted, 'getById() of a published message after late writes');
        Check::ids(Messages::claim($storage), [], 'claimReady() after late writes to a published message');
    }

    /**
     * @return array{OutboxMessage, OutboxMessage} the late worker's copy and the current holder's
     */
    private static function takeOver(StorageInterface $storage): array
    {
        $message = Messages::make(id: 'm-1');
        $late = Messages::saveAndClaim($storage, $message);
        $current = Messages::saveAndClaim($storage, $message);

        return [$late, $current];
    }
}
