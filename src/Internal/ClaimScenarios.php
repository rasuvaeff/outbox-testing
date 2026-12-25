<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use Rasuvaeff\Outbox\OutboxStatus;
use Rasuvaeff\Outbox\StorageInterface;

/**
 * @internal
 */
final class ClaimScenarios
{
    public static function ordersByPriorityThenAge(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-old', createdAt: 0));
        $storage->save(Messages::make(id: 'm-urgent-new', createdAt: 30, priority: 9));
        $storage->save(Messages::make(id: 'm-new', createdAt: 20));
        $storage->save(Messages::make(id: 'm-urgent-old', createdAt: 10, priority: 9));
        $storage->save(Messages::make(id: 'm-low', createdAt: -10, priority: -1));

        Check::ids(Messages::claim($storage), ['m-urgent-old', 'm-urgent-new', 'm-old', 'm-new', 'm-low'], 'claimReady() order');
    }

    public static function honoursLimit(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-1', createdAt: 1));
        $storage->save(Messages::make(id: 'm-2', createdAt: 2));
        $storage->save(Messages::make(id: 'm-3', createdAt: 3));

        Check::ids(Messages::claim($storage, limit: 2), ['m-1', 'm-2'], 'claimReady() with limit 2');
        Check::ids(Messages::claim($storage, limit: 2), ['m-3'], 'the next claimReady()');
    }

    public static function honoursTypes(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-created', createdAt: 1, type: 'order.created'));
        $storage->save(Messages::make(id: 'm-paid', createdAt: 2, type: 'order.paid'));
        $storage->save(Messages::make(id: 'm-shipped', createdAt: 3, type: 'order.shipped'));

        $claimed = $storage->claimReady(
            now: Messages::at(100),
            readyThresholds: [],
            maxAttempts: Messages::MAX_ATTEMPTS,
            types: ['order.paid', 'order.shipped'],
        );

        Check::ids($claimed, ['m-paid', 'm-shipped'], 'claimReady() with a type filter');
        Check::ids(Messages::claim($storage), ['m-created'], 'claimReady() for the remaining type');
    }

    public static function typeFilterIsExact(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-upper', createdAt: 1, type: 'Order.Paid'));
        $storage->save(Messages::make(id: 'm-lower', createdAt: 2, type: 'order.paid'));

        Check::ids($storage->findPending(types: ['Order.Paid']), ['m-upper'], 'findPending() filtered by "Order.Paid" with an "order.paid" message pending');

        $claimed = $storage->claimReady(now: Messages::at(100), readyThresholds: [], maxAttempts: Messages::MAX_ATTEMPTS, types: ['order.paid']);

        Check::ids($claimed, ['m-lower'], 'claimReady() filtered by "order.paid" with an "Order.Paid" message pending');
    }

    public static function claimsOnce(StorageInterface $storage): void
    {
        $claimed = Messages::saveAndClaim($storage, Messages::make(id: 'm-1'));

        Check::same($claimed->getStatus(), OutboxStatus::Processing, 'status of the claimed copy');
        Check::status($storage, 'm-1', OutboxStatus::Processing, 'status in the storage after claimReady()');
        Check::unclaimed($storage->getById('m-1'), 'getById() of a claimed message, claim token');
        Check::ids(Messages::claim($storage), [], 'a second claimReady()');
        Check::ids($storage->findPending(), [], 'findPending() after claimReady()');
    }

    public static function stampsEveryClaim(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-1', createdAt: 1));
        $storage->save(Messages::make(id: 'm-2', createdAt: 2));

        $first = Messages::claim($storage, limit: 1);
        $second = Messages::claim($storage, limit: 1);
        Check::ids($first, ['m-1'], 'the first claimReady()');
        Check::ids($second, ['m-2'], 'the second claimReady()');

        Check::same($first[0]->getClaimToken() === null, expected: false, what: 'the claimed message has no claim token');
        Check::same($first[0]->getClaimToken() === $second[0]->getClaimToken(), expected: false, what: 'two claims share one claim token');
    }

    public static function skipsBackoff(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-waiting', attempts: 1, lastAttemptAt: 100));
        $storage->save(Messages::make(id: 'm-fresh', createdAt: 500));

        $early = $storage->claimReady(now: Messages::at(99), readyThresholds: [1 => Messages::at(99)], maxAttempts: Messages::MAX_ATTEMPTS);
        Check::ids($early, ['m-fresh'], 'claimReady() with a threshold before the last attempt');

        $onTime = $storage->claimReady(now: Messages::at(100), readyThresholds: [1 => Messages::at(100)], maxAttempts: Messages::MAX_ATTEMPTS);
        Check::ids($onTime, ['m-waiting'], 'claimReady() with a threshold equal to the last attempt');
    }

    public static function choosesThresholdByAttempts(StorageInterface $storage): void
    {
        // a delay that grows: the map says how recent the last attempt may be
        // after one attempt, after two, and from three on
        $storage->save(Messages::make(id: 'm-after-1', createdAt: 1, attempts: 1, lastAttemptAt: 100));
        $storage->save(Messages::make(id: 'm-after-2', createdAt: 2, attempts: 2, lastAttemptAt: 100));
        $storage->save(Messages::make(id: 'm-after-4', createdAt: 3, attempts: 4, lastAttemptAt: 80));

        $first = $storage->claimReady(
            now: Messages::at(200),
            // given out of order: the map is read by key
            readyThresholds: [3 => Messages::at(50), 2 => Messages::at(90), 1 => Messages::at(100)],
            maxAttempts: Messages::MAX_ATTEMPTS,
        );
        Check::ids($first, ['m-after-1'], 'claimReady() when only the threshold for one attempt has passed');

        $second = $storage->claimReady(
            now: Messages::at(200),
            readyThresholds: [1 => Messages::at(0), 2 => Messages::at(100), 3 => Messages::at(80)],
            maxAttempts: Messages::MAX_ATTEMPTS,
        );
        Check::ids($second, ['m-after-2', 'm-after-4'], 'claimReady() when the thresholds for two attempts and for three and more have passed');
    }

    public static function thresholdsCoverCountsOutsideTheMap(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-1', createdAt: 1, attempts: 1, lastAttemptAt: 100));

        $early = $storage->claimReady(
            now: Messages::at(200),
            readyThresholds: [2 => Messages::at(99), 3 => Messages::at(150)],
            maxAttempts: Messages::MAX_ATTEMPTS,
        );
        Check::ids($early, [], 'claimReady() for one attempt when the lowest key of the map is two and its threshold has not passed');

        $onTime = $storage->claimReady(
            now: Messages::at(200),
            readyThresholds: [2 => Messages::at(100), 3 => Messages::at(0)],
            maxAttempts: Messages::MAX_ATTEMPTS,
        );
        Check::ids($onTime, ['m-1'], 'claimReady() for one attempt when the lowest key of the map is two and its threshold has passed');

        Check::same($storage->release($onTime[0]->withAttempt(Messages::at(200))), expected: true, what: 'release()');

        $noThresholds = $storage->claimReady(now: Messages::at(200), readyThresholds: [], maxAttempts: Messages::MAX_ATTEMPTS);
        Check::ids($noThresholds, ['m-1'], 'claimReady() with an empty map right after an attempt');
    }

    public static function handsOutExhausted(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-exhausted', createdAt: 1, attempts: 3, lastAttemptAt: 100));
        $storage->save(Messages::make(id: 'm-one-left', createdAt: 2, attempts: 2, lastAttemptAt: 100));

        $claimed = $storage->claimReady(now: Messages::at(0), readyThresholds: [1 => Messages::at(0)], maxAttempts: 3);

        Check::ids($claimed, ['m-exhausted'], 'claimReady() inside the backoff of a message that is out of attempts');
    }
}
