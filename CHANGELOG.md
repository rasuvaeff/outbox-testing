# Changelog

## 0.3.0 — 2026-12-25

- **Breaking: needs `rasuvaeff/outbox` ^1.0.** The scenarios call `claimReady(now, readyThresholds, maxAttempts, …)` and expect a claim to be stamped with that `now`. The clock handed to the factory is now wrong on purpose, weeks ahead: a storage that still stamps claims with a clock of its own fails the stale-claim scenarios. The factory signature is unchanged.
- Four new scenarios, 43 in all: `claimReady` takes the threshold of a message from its attempt count (a map of several entries, given out of key order); the lowest and the highest threshold cover the attempt counts outside the map, and an empty map holds nothing back; `saveBatch` refuses an id the storage already holds, and one that occurs twice in the list, with `DuplicateMessageException` and records nothing.

## 0.2.0 — 2026-12-25

- Three scenarios for exact comparison: ids that differ only in case are different messages; the type filter of `findPending()` and `claimReady()` tells such types apart; `deleteByAggregate()` tells such aggregates and types apart. 28 scenarios for `StorageInterface` and 11 for `ManageableStorageInterface` now. A storage on a MySQL or MariaDB table whose `varchar` columns use the default collation passes 0.1 and fails these three (#2).

## 0.1.0 — 2026-12-24

- Initial release: 26 scenarios for `StorageInterface` and 10 for `ManageableStorageInterface` of `rasuvaeff/outbox` ^0.1, with no test framework dependency.
