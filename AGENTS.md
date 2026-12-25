# AGENTS.md — outbox-testing

Guidance for AI agents working on this package. Read before changing code.

## What this is

Contract checks for storages of `rasuvaeff/outbox`, as named scenarios that
need no test framework. Namespace: `Rasuvaeff\OutboxTesting`.

Public API:
- `StorageContract::scenarios()` — checks of `StorageInterface`.
- `StorageContract::manageableScenarios()` — checks of `ManageableStorageInterface`.
- `StorageScenario`, `ManageableStorageScenario` — `$name`, `run(Closure $factory)`.
- `ContractViolationException`.

Everything under `Internal\` is `@internal`: the scenario bodies
(`WriteScenarios`, `ClaimScenarios`, `OutcomeScenarios`, `LateWorkerScenarios`,
`OperatorScenarios`), the `Check` helpers, the `Messages` fixtures and
`FarOffClock`.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **A check must be able to fail.** Every check in a scenario needs a defect
   in `tests/Support/DefectiveStorage.php` that trips it first. A check that
   no defect reaches is removed or reordered, not kept "to be safe": the
   mutation gate treats it as a surviving `MethodCallRemoval`.
4. **Preserve the public contract.** A scenario name is public: consumers see
   it as a data-set name. Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## Invariants & gotchas

- **The core must not require this package, even for dev.** `rasuvaeff/outbox`
  is this package's dependency; the reverse edge is a cycle, and the core's
  first CI could not install. The core's `InMemoryStorage` is therefore checked
  here, in `StorageContractTest`.
- **Scenarios must pass under both policies** for an acknowledged message: kept
  as `Published`, or removed. Use `Check::published()` after an
  acknowledgement, never a bare status check.
- **Whole seconds, UTC.** SQL backends store `Y-m-d H:i:s`. `Messages::at()`
  is the only source of moments; `Check::moment()` compares in UTC.
- **The clock handed to the factory is wrong on purpose** (`FarOffClock`,
  weeks ahead of every moment a scenario uses). Since `rasuvaeff/outbox` 1.0
  the age of a claim is counted from the `$now` passed to `claimReady()`; a
  storage that still stamps claims with its own clock reads this one and
  fails the stale-claim scenarios. `Messages::claim()` takes the moment of the
  claim, the start of the scenario's time by default. No scenario moves a
  clock any more.
- **Thresholds are a map, and scenarios feed one with several entries**, out
  of key order. With the core's own `RetryPolicy` the map has one entry, so a
  storage that reads only that one passes everything a `Processor` does to it
  today and breaks the day a growing delay is added. Keep the multi-entry
  scenarios.
- **A claim is lost in two ways in the scenarios.** `LateWorkerScenarios` loses
  it with `StorageInterface` alone (record the id again, claim again);
  `OperatorScenarios` loses it through `releaseStaleClaims()`. Keep both: a
  storage that is not manageable still has to fence.
- **`tests/fixtures/defect-reports.json` pins the whole matrix**: every defect,
  the scenarios it trips, and the report of each. After changing a scenario or
  a defect, regenerate it with
  `UPDATE_DEFECT_REPORTS=1 composer test` and read the diff: a scenario that
  stopped noticing a defect shows up there and nowhere else.
- **`DefectiveStorage` is written independently of `InMemoryStorage`** on
  purpose. Do not turn it into a decorator of the core's storage: it is the
  second opinion on what the contract means.
- **Fixture integers are excluded from mutation** (`IncrementInteger`,
  `DecrementInteger` on `Internal\*Scenarios`, see `infection.json5`). Moving a
  moment or a priority by one gives an equally valid scenario. Every other
  mutator stays on; `minMsi` is measured with that exclusion.
- A multi-line `Check::…(` call puts an argument alone on a line, which pcov
  reports as not covered. Keep each check on one line.
- Code: `declare(strict_types=1)`, `final readonly class`, `#[\Override]`,
  explicit types.
- `examples/` is part of the public contract: keep scripts runnable and update
  `examples/README.md` when example usage changes.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

- **Ids, types and aggregate ids are compared exactly.** The three "differ
  only in case" scenarios fail on a MySQL or MariaDB table whose `varchar`
  columns use the default collation; that is the defect they exist to catch.
  Do not relax them to make such a table pass.

## When you finish

- Update `README.md` **and `README.ru.md`** (both languages, same commit;
  and `examples/` if usage changed); update `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects public API or release safety,
  also run `make release-check`. Paste the output.
