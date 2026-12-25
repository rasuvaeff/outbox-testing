# Changelog

## 0.2.0 — 2026-12-25

- Three scenarios for exact comparison: ids that differ only in case are different messages; the type filter of `findPending()` and `claimReady()` tells such types apart; `deleteByAggregate()` tells such aggregates and types apart. 28 scenarios for `StorageInterface` and 11 for `ManageableStorageInterface` now. A storage on a MySQL or MariaDB table whose `varchar` columns use the default collation passes 0.1 and fails these three (#2).

## 0.1.0 — 2026-12-24

- Initial release: 26 scenarios for `StorageInterface` and 10 for `ManageableStorageInterface` of `rasuvaeff/outbox` ^0.1, with no test framework dependency.
