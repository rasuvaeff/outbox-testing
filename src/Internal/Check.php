<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Rasuvaeff\Outbox\OutboxMessage;
use Rasuvaeff\Outbox\OutboxStatus;
use Rasuvaeff\Outbox\StorageInterface;
use Rasuvaeff\OutboxTesting\ContractViolationException;

/**
 * @internal
 */
final class Check
{
    public static function same(mixed $actual, mixed $expected, string $what): void
    {
        if ($actual !== $expected) {
            throw new ContractViolationException(sprintf(
                '%s: expected %s, got %s',
                $what,
                self::export($expected),
                self::export($actual),
            ));
        }
    }

    /**
     * @param list<OutboxMessage> $messages
     * @param list<string> $expected
     */
    public static function ids(array $messages, array $expected, string $what): void
    {
        self::same(
            array_map(static fn(OutboxMessage $message): string => $message->getId(), $messages),
            $expected,
            $what,
        );
    }

    public static function moment(?DateTimeImmutable $actual, ?DateTimeImmutable $expected, string $what): void
    {
        self::same(self::utc($actual), self::utc($expected), $what);
    }

    /**
     * Every field a storage persists; the claim token is not one of them.
     */
    public static function message(?OutboxMessage $actual, OutboxMessage $expected, string $what): void
    {
        if (!$actual instanceof OutboxMessage) {
            throw new ContractViolationException(sprintf('%s: the message is not in the storage', $what));
        }

        self::same($actual->getId(), $expected->getId(), $what . ', id');
        self::same($actual->getType(), $expected->getType(), $what . ', type');
        self::same($actual->getPayload(), $expected->getPayload(), $what . ', payload');
        self::same($actual->getStatus(), $expected->getStatus(), $what . ', status');
        self::moment($actual->getCreatedAt(), $expected->getCreatedAt(), $what . ', createdAt');
        self::same($actual->getAttempts(), $expected->getAttempts(), $what . ', attempts');
        self::moment($actual->getLastAttemptAt(), $expected->getLastAttemptAt(), $what . ', lastAttemptAt');
        self::same($actual->getAggregateId(), $expected->getAggregateId(), $what . ', aggregateId');
        self::same($actual->getPriority(), $expected->getPriority(), $what . ', priority');
    }

    /**
     * What the storage holds under the id of $expected is $expected.
     */
    public static function stored(StorageInterface $storage, OutboxMessage $expected, string $what): void
    {
        self::message($storage->getById($expected->getId()), $expected, $what);
    }

    public static function status(StorageInterface $storage, string $id, OutboxStatus $expected, string $what): void
    {
        self::same($storage->getById($id)?->getStatus(), $expected, $what);
    }

    /**
     * The status of every given message, in order; null for one the storage
     * does not hold.
     *
     * @param list<string> $ids
     * @param list<?string> $expected
     */
    public static function statuses(StorageInterface $storage, array $ids, array $expected, string $what): void
    {
        self::same(
            array_map(static fn(string $id): ?string => $storage->getById($id)?->getStatus()->value, $ids),
            $expected,
            $what,
        );
    }

    /**
     * A copy that was read, not claimed, carries no claim token.
     */
    public static function unclaimed(?OutboxMessage $message, string $what): void
    {
        self::same($message?->getClaimToken(), null, $what);
    }

    /**
     * @param \Closure(): mixed $call
     * @param class-string<\Throwable> $exception
     */
    public static function throws(\Closure $call, string $exception, string $what): void
    {
        try {
            $call();
        } catch (\Throwable $thrown) {
            if ($thrown instanceof $exception) {
                return;
            }

            throw new ContractViolationException(sprintf('%s: expected %s, got %s', $what, $exception, $thrown::class), previous: $thrown);
        }

        throw new ContractViolationException(sprintf('%s: expected %s, nothing was thrown', $what, $exception));
    }

    public static function absent(StorageInterface $storage, string $id, string $what): void
    {
        if ($storage->getById($id) instanceof OutboxMessage) {
            throw new ContractViolationException(sprintf('%s: message "%s" is in the storage', $what, $id));
        }
    }

    /**
     * A storage either keeps an acknowledged message as `Published` or removes
     * it; both are within the contract.
     */
    public static function published(StorageInterface $storage, OutboxMessage $expected, string $what): void
    {
        $actual = $storage->getById($expected->getId());

        if ($actual instanceof OutboxMessage) {
            self::message($actual, $expected->withStatus(OutboxStatus::Published), $what);
        }
    }

    private static function utc(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function export(mixed $value): string
    {
        if ($value instanceof OutboxStatus) {
            return $value->value;
        }

        if (\is_string($value) && \strlen($value) > 80) {
            return sprintf('a string of %d bytes', \strlen($value));
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? get_debug_type($value) : $json;
    }
}
