---
name: rasuvaeff-outbox-testing
description: >-
  Contract checks for rasuvaeff/outbox storages with rasuvaeff/outbox-testing —
  StorageContract::scenarios(), manageableScenarios(), StorageScenario::run().
  Use when writing or reviewing a StorageInterface or
  ManageableStorageInterface implementation, when a contract scenario fails, or
  when wiring the scenarios into a Testo or PHPUnit data provider in a project
  that has this package installed.
---

# rasuvaeff/outbox-testing

Named scenarios that tell whether a storage of `rasuvaeff/outbox` does what
the core relies on. No test framework dependency. Namespace
`Rasuvaeff\OutboxTesting\`.

## Safety rules — verify these on every change

1. **Never run the scenarios against real data.** They write and delete
   freely. Use a test database or an in-memory storage.

2. **The factory returns an EMPTY storage.** Every scenario starts from
   nothing. Truncate the table or create a new database inside the factory —
   rows left by the previous scenario make the next one fail with a misleading
   report.

3. **A claim is stamped with the `$now` passed to `claimReady()`, not with a
   clock of the storage's own.** The clock the factory receives is wrong on
   purpose, weeks ahead: pass it on if the storage takes one, and a storage
   that stamps claims with it fails the
   `findStaleClaims…`/`releaseStaleClaims…` scenarios. Likewise the
   `readyThresholds` map is read by key — a storage that takes only its first
   entry fails `claimReady takes the threshold of a message from its attempt
   count`.

4. **Do not weaken a storage to make a scenario pass, and do not skip a
   scenario.** A failure names the step, the expected value and the storage's
   answer; fix the storage. Typical causes: a worker outcome written with an
   upsert (creates rows, overrides a published message), a `WHERE` without the
   message id (settles the whole claim), a `WHERE` without the claim token.

## Wiring

```php
use Psr\Clock\ClockInterface;
use Rasuvaeff\OutboxTesting\ManageableStorageScenario;
use Rasuvaeff\OutboxTesting\StorageContract;
use Rasuvaeff\OutboxTesting\StorageScenario;

// data provider
foreach ([...StorageContract::scenarios(), ...StorageContract::manageableScenarios()] as $name => $scenario) {
    yield $name => [$scenario];
}

// test body
$scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage($this->emptyDatabase(), $clock));
```

- Testo: `#[ExpectNoAssertions]` on the test method.
- PHPUnit: `#[DoesNotPerformAssertions]`.
- A storage that implements only `StorageInterface` runs
  `StorageContract::scenarios()` alone.
- Run the scenarios once per configuration you ship: a storage that keeps an
  acknowledged message as `Published` and one that deletes it both pass.

## What a failure looks like

`ContractViolationException` with a message such as
`release() under a lost claim: expected false, got true`. The scenario name is
the data-set name.

## Not covered — test these yourself

- two processes claiming at once, locking, `SKIP LOCKED`;
- the transaction the application records in;
- `saveBatch()` rejecting an id the storage already holds.
