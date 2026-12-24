<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Tests;

use Rasuvaeff\Outbox\InMemoryStorage;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\OutboxStatus;
use Rasuvaeff\OutboxTesting\ContractViolationException;
use Rasuvaeff\OutboxTesting\Internal\Check;
use Rasuvaeff\OutboxTesting\Internal\Messages;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(Check::class)]
final class CheckTest
{
    #[ExpectNoAssertions]
    public function equalValuesPass(): void
    {
        Check::same(1, 1, 'count');
        Check::ids([Messages::make(id: 'a'), Messages::make(id: 'b')], ['a', 'b'], 'ids');
        Check::moment(Messages::at(5), Messages::at(5)->setTimezone(new \DateTimeZone('Asia/Tokyo')), 'moment');
        Check::moment(null, null, 'moment');
        Check::message(Messages::make(id: 'a')->withClaimToken('claim-1'), Messages::make(id: 'a'), 'message');
    }

    #[DataProvider('mismatchProvider')]
    public function aMismatchIsReported(mixed $actual, mixed $expected, string $report): void
    {
        Assert::same(self::report(static fn() => Check::same($actual, $expected, 'value')), $report);
    }

    /**
     * @return iterable<string, array{mixed, mixed, string}>
     */
    public static function mismatchProvider(): iterable
    {
        yield 'strict' => [1, '1', 'value: expected "1", got 1'];
        yield 'zero is not hidden' => [0, false, 'value: expected false, got 0'];
        yield 'status' => [OutboxStatus::Failed, OutboxStatus::Pending, 'value: expected pending, got failed'];
        yield 'unicode and slashes are readable' => ['a/б', null, 'value: expected null, got "a/б"'];
        yield 'a string of 80 bytes is printed' => [str_repeat('x', 80), '', 'value: expected "", got "' . str_repeat('x', 80) . '"'];
        yield 'a longer string is summarised' => [str_repeat('x', 81), '', 'value: expected "", got a string of 81 bytes'];
        yield 'invalid UTF-8 does not hide the report' => ["\xB1", '', 'value: expected "", got null'];
    }

    public function idsAreComparedInOrder(): void
    {
        Assert::same(
            self::report(static fn() => Check::ids([Messages::make(id: 'b'), Messages::make(id: 'a')], ['a', 'b'], 'claimReady()')),
            'claimReady(): expected ["a","b"], got ["b","a"]',
        );
    }

    public function momentsAreReportedInUtc(): void
    {
        Assert::same(
            self::report(static fn() => Check::moment(Messages::at(1)->setTimezone(new \DateTimeZone('Asia/Tokyo')), null, 'lastAttemptAt')),
            'lastAttemptAt: expected null, got "2026-01-01 00:00:01"',
        );
    }

    #[DataProvider('fieldProvider')]
    public function everyStoredFieldIsCompared(OutboxMessage $actual, string $report): void
    {
        $expected = new OutboxMessage(
            id: 'm-1',
            type: 'order.created',
            payload: '{}',
            status: OutboxStatus::Pending,
            createdAt: Messages::at(1),
            attempts: 1,
            lastAttemptAt: Messages::at(2),
            aggregateId: 'order-1',
            priority: 3,
        );

        Assert::same(self::report(static fn() => Check::message($actual, $expected, 'getById()')), $report);
    }

    /**
     * @return iterable<string, array{OutboxMessage, string}>
     */
    public static function fieldProvider(): iterable
    {
        $make = static fn(
            string $id = 'm-1',
            string $type = 'order.created',
            string $payload = '{}',
            OutboxStatus $status = OutboxStatus::Pending,
            int $createdAt = 1,
            int $attempts = 1,
            ?int $lastAttemptAt = 2,
            ?string $aggregateId = 'order-1',
            int $priority = 3,
        ): OutboxMessage => new OutboxMessage(
            id: $id,
            type: $type,
            payload: $payload,
            status: $status,
            createdAt: Messages::at($createdAt),
            attempts: $attempts,
            lastAttemptAt: $lastAttemptAt === null ? null : Messages::at($lastAttemptAt),
            aggregateId: $aggregateId,
            priority: $priority,
        );

        yield 'id' => [$make(id: 'm-2'), 'getById(), id: expected "m-1", got "m-2"'];
        yield 'type' => [$make(type: 'order.paid'), 'getById(), type: expected "order.created", got "order.paid"'];
        yield 'payload' => [$make(payload: '[]'), 'getById(), payload: expected "{}", got "[]"'];
        yield 'status' => [$make(status: OutboxStatus::Failed), 'getById(), status: expected pending, got failed'];
        yield 'createdAt' => [$make(createdAt: 9), 'getById(), createdAt: expected "2026-01-01 00:00:01", got "2026-01-01 00:00:09"'];
        yield 'attempts' => [$make(attempts: 2), 'getById(), attempts: expected 1, got 2'];
        yield 'lastAttemptAt' => [$make(lastAttemptAt: null), 'getById(), lastAttemptAt: expected "2026-01-01 00:00:02", got null'];
        yield 'aggregateId' => [$make(aggregateId: null), 'getById(), aggregateId: expected "order-1", got null'];
        yield 'priority' => [$make(priority: 4), 'getById(), priority: expected 3, got 4'];
    }

    public function aMissingMessageIsReported(): void
    {
        $storage = new InMemoryStorage();

        Assert::same(
            self::report(static fn() => Check::stored($storage, Messages::make(id: 'm-1'), 'getById()')),
            'getById(): the message is not in the storage',
        );
    }

    public function aPresentMessageIsReportedWhereNoneIsExpected(): void
    {
        $storage = new InMemoryStorage();
        $storage->save(Messages::make(id: 'm-1'));

        Assert::same(
            self::report(static fn() => Check::absent($storage, 'm-1', 'getById()')),
            'getById(): message "m-1" is in the storage',
        );
        Assert::same(self::report(static fn() => Check::absent($storage, 'm-2', 'getById()')), null);
    }

    public function aMissingMessageHasNoStatusAndNoToken(): void
    {
        $storage = new InMemoryStorage();

        Assert::same(
            self::report(static fn() => Check::status($storage, 'm-1', OutboxStatus::Pending, 'status')),
            'status: expected pending, got null',
        );
        Assert::same(self::report(static fn() => Check::unclaimed(null, 'claim token')), null);
        Assert::same(
            self::report(static fn() => Check::unclaimed(Messages::make(id: 'm-1')->withClaimToken('claim-1'), 'claim token')),
            'claim token: expected null, got "claim-1"',
        );
    }

    public function statusesAreListedInOrderWithNullForAMissingMessage(): void
    {
        $storage = new InMemoryStorage();
        $storage->save(Messages::make(id: 'm-1'));

        Assert::same(self::report(static fn() => Check::statuses($storage, ['m-1', 'm-2'], ['pending', null], 'statuses')), null);
        Assert::same(
            self::report(static fn() => Check::statuses($storage, ['m-2', 'm-1'], ['pending', null], 'statuses')),
            'statuses: expected ["pending",null], got [null,"pending"]',
        );
    }

    public function anAcknowledgedMessageMayBeKeptOrRemoved(): void
    {
        $storage = new InMemoryStorage();
        $message = Messages::make(id: 'm-1', attempts: 1, lastAttemptAt: 5);

        Assert::same(self::report(static fn() => Check::published($storage, $message, 'getById()')), null);

        $storage->save($message->withStatus(OutboxStatus::Published));
        Assert::same(self::report(static fn() => Check::published($storage, $message, 'getById()')), null);

        $storage->save($message);
        Assert::same(
            self::report(static fn() => Check::published($storage, $message, 'getById()')),
            'getById(), status: expected published, got pending',
        );
    }

    /**
     * @param \Closure(): void $check
     */
    private static function report(\Closure $check): ?string
    {
        try {
            $check();
        } catch (ContractViolationException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
