# rasuvaeff/outbox-testing

[![Stable Version](https://poser.pugx.org/rasuvaeff/outbox-testing/v/stable)](https://packagist.org/packages/rasuvaeff/outbox-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/outbox-testing/downloads)](https://packagist.org/packages/rasuvaeff/outbox-testing)
[![Build](https://github.com/rasuvaeff/outbox-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/outbox-testing/actions)
[![Static analysis](https://github.com/rasuvaeff/outbox-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/outbox-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/outbox-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/outbox-testing)
[![License](https://poser.pugx.org/rasuvaeff/outbox-testing/license)](https://packagist.org/packages/rasuvaeff/outbox-testing)

[Русская версия](README.ru.md)

Contract checks for storages of [`rasuvaeff/outbox`](https://github.com/rasuvaeff/outbox):
43 named scenarios that tell whether your `StorageInterface` or
`ManageableStorageInterface` implementation does what the core relies on. No
test framework is required.

> Using an AI coding assistant? [llms.txt](llms.txt) has a compact API reference you can use.

## Requirements

- PHP 8.3+
- `rasuvaeff/outbox` ^0.1
- `psr/clock` ^1.0

## Installation

```bash
composer require --dev rasuvaeff/outbox-testing
```

## Usage

A scenario takes a factory of an **empty** storage and throws
`ContractViolationException` when the storage answers differently from what the
contract says. Feed the scenarios to a data provider.

Testo:

```php
use Psr\Clock\ClockInterface;
use Rasuvaeff\OutboxTesting\ManageableStorageScenario;
use Rasuvaeff\OutboxTesting\StorageContract;
use Rasuvaeff\OutboxTesting\StorageScenario;
use Testo\Assert\ExpectNoAssertions;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
final class MyStorageContractTest
{
    #[ExpectNoAssertions]
    #[DataProvider('scenarios')]
    public function meetsTheContract(StorageScenario|ManageableStorageScenario $scenario): void
    {
        $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage($this->emptyDatabase(), $clock));
    }

    public static function scenarios(): iterable
    {
        foreach ([...StorageContract::scenarios(), ...StorageContract::manageableScenarios()] as $name => $scenario) {
            yield $name => [$scenario];
        }
    }
}
```

PHPUnit:

```php
#[DataProvider('scenarios')]
#[DoesNotPerformAssertions]
public function testMeetsTheContract(StorageScenario|ManageableStorageScenario $scenario): void
{
    $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage($this->emptyDatabase(), $clock));
}
```

A violation names the step, what was expected and what the storage answered:

```text
release() under a lost claim: expected false, got true
```

### What the factory must do

| Requirement | Why |
|---|---|
| Return a storage that holds nothing | every scenario starts from an empty storage; truncate the table or create a new database in the factory |
| Pass the given clock on, if the storage takes one | the clock is wrong on purpose — weeks ahead. The age of a claim is counted from the moment passed to `claimReady()`; a storage that stamps claims with its own clock fails the stale-claim scenarios. A storage without a clock ignores the argument |
| Build the storage as production does | the scenarios pass under either policy for an acknowledged message (kept as `Published` or removed); run them once per configuration you ship |

### API

| Member | Purpose |
|---|---|
| `StorageContract::scenarios()` | 32 checks of `StorageInterface`, `array<name, StorageScenario>` |
| `StorageContract::manageableScenarios()` | 11 checks of `ManageableStorageInterface`, `array<name, ManageableStorageScenario>` |
| `StorageScenario::$name`, `ManageableStorageScenario::$name` | the scenario name, same as the array key |
| `StorageScenario::run(Closure $factory)` | `Closure(ClockInterface): StorageInterface` |
| `ManageableStorageScenario::run(Closure $factory)` | `Closure(ClockInterface): ManageableStorageInterface` |
| `ContractViolationException` | what a failed check throws |

### What is checked

| Group | Scenarios |
|---|---|
| Recording | read back unchanged; ids that differ only in case are different messages; the same id is replaced; a published message recorded again is pending; recording drops the claim; a payload over 64 KiB survives; `saveBatch()` |
| Listing | `findPending()` order, type filter, limit, and that it claims nothing |
| Claiming | priority then age; limit; type filter, exact to the case; a claimed message is `Processing` and is not claimed twice; every claim has its own token; backoff boundary; a message out of attempts is handed out |
| Outcomes | `release()`, `markFailed()`, `markPublished()`, `markPublishedBatch()` store the attempts of the given copy; `markFailed()` without a claim; an outcome touches only its own message; a worker write never creates a message |
| Lost claim | `release()` and `markFailed()` under a lost claim change nothing; `markPublished()` still lands; a published message stays published |
| Operator | `stats()`; `findFailed()`; `requeue()`; stale claims found and released without spending an attempt; the worker whose claim was released is refused; `deleteByStatus()`; `deleteByAggregate()`, exact to the case for aggregates and types; a message erased while claimed does not come back |

### What is not checked

- Two processes claiming at once, locking and `SKIP LOCKED`.
- The transaction the application records in.
- That `saveBatch()` rejects an id the storage already holds: the core leaves
  that error to the backend.

These stay with the backend's own integration tests.

## Security

The scenarios write and delete freely. Run them against a test database or an
in-memory storage, never against a table that holds real messages.

## Examples

Runnable scripts live in [`examples/`](examples/).

## Development

```bash
make build        # full gate: validate + normalize + require-checker + cs + psalm + test
make cs-fix
make psalm
make test
make mutation
```

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
