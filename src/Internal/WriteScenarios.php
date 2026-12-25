<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use Rasuvaeff\Outbox\DuplicateMessageException;
use Rasuvaeff\Outbox\OutboxStatus;
use Rasuvaeff\Outbox\StorageInterface;

/**
 * @internal
 */
final class WriteScenarios
{
    public static function readsBackUnchanged(StorageInterface $storage): void
    {
        $full = Messages::make(
            id: 'm-full',
            createdAt: 10,
            type: 'order.paid',
            priority: 7,
            aggregateId: 'order-7',
            attempts: 2,
            lastAttemptAt: 30,
            payload: '{"name":"Жанна","note":"a\nb"}',
        );
        $bare = Messages::make(id: 'm-bare', priority: -3);

        $storage->save($full);
        $storage->save($bare);

        Check::stored($storage, $full, 'getById() after save()');
        Check::stored($storage, $bare, 'getById() after save() of a message without optional fields');
        Check::unclaimed($storage->getById('m-full'), 'getById() after save(), claim token');
    }

    public static function idsDifferingInCaseAreDifferent(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-A', payload: '{"case":"upper"}'));
        $storage->save(Messages::make(id: 'm-a', payload: '{"case":"lower"}'));

        Check::same(
            [$storage->getById('m-A')?->getPayload(), $storage->getById('m-a')?->getPayload()],
            ['{"case":"upper"}', '{"case":"lower"}'],
            'the payloads of "m-A" and "m-a" after saving both',
        );
    }

    public static function replacesTheSameId(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-1', type: 'order.created', aggregateId: 'order-1'));
        $replacement = Messages::make(
            id: 'm-1',
            createdAt: 5,
            type: 'order.changed',
            priority: 2,
            aggregateId: 'order-2',
            payload: '{"v":2}',
        );

        $storage->save($replacement);

        Check::stored($storage, $replacement, 'getById() after a second save() of the same id');
    }

    public static function reRecordsPublished(StorageInterface $storage): void
    {
        $message = Messages::make(id: 'm-1');
        $storage->markPublished(Messages::saveAndClaim($storage, $message));

        $storage->save($message);

        Check::stored($storage, $message, 'getById() after save() of a published message');
    }

    public static function saveDropsTheClaim(StorageInterface $storage): void
    {
        $message = Messages::make(id: 'm-1');
        $claimed = Messages::saveAndClaim($storage, $message);

        $storage->save($message);

        Check::stored($storage, $message, 'getById() after save() of a claimed message');
        Check::same($storage->release($claimed->withAttempt(Messages::at(50))), expected: false, what: 'release() by the worker whose claim save() replaced');
        Check::stored($storage, $message, 'getById() after the refused release()');
    }

    public static function keepsLargePayload(StorageInterface $storage): void
    {
        // past 65 535 bytes: where a MySQL TEXT column ends
        $message = Messages::make(id: 'm-large', payload: str_repeat('0123456789abcdef', 6000));

        $storage->save($message);

        Check::stored($storage, $message, 'getById() after save() of a large payload');
    }

    public static function findPendingListsWithoutClaiming(StorageInterface $storage): void
    {
        $storage->save(Messages::make(id: 'm-a', createdAt: 0, type: 'order.created'));
        $storage->save(Messages::make(id: 'm-b', createdAt: 10, type: 'order.paid', priority: 5));
        $storage->save(Messages::make(id: 'm-c', createdAt: 5, type: 'order.paid'));
        $storage->save(Messages::make(id: 'm-failed', createdAt: 1, status: OutboxStatus::Failed, attempts: 5, lastAttemptAt: 2));

        $pending = $storage->findPending();
        Check::ids($pending, ['m-b', 'm-a', 'm-c'], 'findPending()');
        Check::unclaimed($pending[0], 'findPending(), claim token');
        Check::ids($storage->findPending(), ['m-b', 'm-a', 'm-c'], 'findPending() called again');
        Check::ids($storage->findPending(types: ['order.paid']), ['m-b', 'm-c'], 'findPending() with a type filter');
        Check::ids($storage->findPending(limit: 2), ['m-b', 'm-a'], 'findPending() with a limit');
    }

    public static function saveBatchRecordsEvery(StorageInterface $storage): void
    {
        $storage->saveBatch([]);

        $messages = [
            Messages::make(id: 'm-1', createdAt: 1, aggregateId: 'order-1'),
            Messages::make(id: 'm-2', createdAt: 2, type: 'order.paid', priority: 4),
            Messages::make(id: 'm-3', createdAt: 3, payload: '{"n":3}'),
        ];

        $storage->saveBatch($messages);

        foreach ($messages as $message) {
            Check::stored($storage, $message, 'getById() after saveBatch()');
        }

        Check::ids($storage->findPending(), ['m-2', 'm-1', 'm-3'], 'findPending() after saveBatch()');
    }

    public static function saveBatchRefusesStoredId(StorageInterface $storage): void
    {
        $stored = Messages::make(id: 'm-taken', createdAt: 1, payload: '{"n":1}');
        $storage->save($stored);
        $batch = [Messages::make(id: 'm-new', createdAt: 2), Messages::make(id: 'm-taken', createdAt: 3, payload: '{"n":2}')];

        Check::throws(static fn() => $storage->saveBatch($batch), DuplicateMessageException::class, 'saveBatch() with an id the storage already holds');
        Check::stored($storage, $stored, 'getById() of the stored message after the refused saveBatch()');
        Check::absent($storage, 'm-new', 'the other message of the refused saveBatch()');
    }

    public static function saveBatchRefusesRepeatedId(StorageInterface $storage): void
    {
        $batch = [Messages::make(id: 'm-1', createdAt: 1), Messages::make(id: 'm-2', createdAt: 2), Messages::make(id: 'm-1', createdAt: 3)];

        Check::throws(static fn() => $storage->saveBatch($batch), DuplicateMessageException::class, 'saveBatch() with one id twice in the list');
        Check::ids($storage->findPending(), [], 'findPending() after the refused saveBatch()');
    }
}
