<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Tests;

use Psr\Clock\ClockInterface;
use Rasuvaeff\Outbox\InMemoryStorage;
use Rasuvaeff\Outbox\ManageableStorageInterface;
use Rasuvaeff\OutboxTesting\ContractViolationException;
use Rasuvaeff\OutboxTesting\Internal\Check;
use Rasuvaeff\OutboxTesting\Internal\ClaimScenarios;
use Rasuvaeff\OutboxTesting\Internal\FarOffClock;
use Rasuvaeff\OutboxTesting\Internal\LateWorkerScenarios;
use Rasuvaeff\OutboxTesting\Internal\Messages;
use Rasuvaeff\OutboxTesting\Internal\OperatorScenarios;
use Rasuvaeff\OutboxTesting\Internal\OutcomeScenarios;
use Rasuvaeff\OutboxTesting\Internal\WriteScenarios;
use Rasuvaeff\OutboxTesting\ManageableStorageScenario;
use Rasuvaeff\OutboxTesting\StorageContract;
use Rasuvaeff\OutboxTesting\StorageScenario;
use Rasuvaeff\OutboxTesting\Tests\Support\Defect;
use Rasuvaeff\OutboxTesting\Tests\Support\DefectiveStorage;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(StorageContract::class)]
#[Covers(StorageScenario::class)]
#[Covers(ManageableStorageScenario::class)]
#[Covers(ContractViolationException::class)]
#[Covers(Check::class)]
#[Covers(Messages::class)]
#[Covers(FarOffClock::class)]
#[Covers(WriteScenarios::class)]
#[Covers(ClaimScenarios::class)]
#[Covers(OutcomeScenarios::class)]
#[Covers(LateWorkerScenarios::class)]
#[Covers(OperatorScenarios::class)]
final class StorageContractTest
{
    #[ExpectNoAssertions]
    #[DataProvider('scenarioProvider')]
    public function theCoreInMemoryStorageMeetsTheContract(StorageScenario|ManageableStorageScenario $scenario): void
    {
        $scenario->run(static fn(ClockInterface $clock): ManageableStorageInterface => new InMemoryStorage());
    }

    #[ExpectNoAssertions]
    #[DataProvider('scenarioProvider')]
    public function aStorageThatKeepsPublishedMessagesMeetsTheContract(StorageScenario|ManageableStorageScenario $scenario): void
    {
        $scenario->run(static fn(ClockInterface $clock): ManageableStorageInterface => new DefectiveStorage($clock));
    }

    #[ExpectNoAssertions]
    #[DataProvider('scenarioProvider')]
    public function aStorageThatDeletesPublishedMessagesMeetsTheContract(StorageScenario|ManageableStorageScenario $scenario): void
    {
        $scenario->run(static fn(ClockInterface $clock): ManageableStorageInterface => new DefectiveStorage(clock: $clock, deletePublished: true));
    }

    /**
     * The whole matrix, pinned: which scenarios every defect trips and what
     * each of them reports. A scenario that stops noticing a defect, or
     * starts tripping on another check, shows up here.
     *
     * Regenerate with `UPDATE_DEFECT_REPORTS=1 composer test` and read the diff.
     */
    public function theReportsOfEveryDefectArePinned(): void
    {
        $reports = self::reports();
        $file = __DIR__ . '/fixtures/defect-reports.json';
        $json = json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

        if (getenv('UPDATE_DEFECT_REPORTS') === '1') {
            file_put_contents($file, $json);
        }

        Assert::same($json, (string) file_get_contents($file));
    }

    public function everyDefectIsCaughtAndEveryScenarioCanFail(): void
    {
        $toothless = array_fill_keys(array_keys(self::all()), value: true);
        $uncaught = [];

        foreach (self::reports() as $defect => $reports) {
            if ($reports === []) {
                $uncaught[] = $defect;
            }

            foreach (array_keys($reports) as $scenario) {
                unset($toothless[$scenario]);
            }
        }

        Assert::same($uncaught, []);
        Assert::same(array_keys($toothless), []);
    }

    public function scenariosAreKeyedByTheirNames(): void
    {
        foreach (self::all() as $name => $scenario) {
            Assert::same($scenario->name, $name);
        }

        Assert::same(\count(StorageContract::scenarios()), 32);
        Assert::same(\count(StorageContract::manageableScenarios()), 11);
    }

    /**
     * The clock a scenario hands to the factory is there to be wrong: a
     * storage that stamps claims with it, instead of with the moment passed to
     * `claimReady()`, must fail the stale-claim scenarios.
     */
    public function theClockOfTheScenarioDisagreesWithTheClaimTime(): void
    {
        $clocks = [];
        $scenario = StorageContract::manageableScenarios()['findStaleClaims lists claims older than the threshold'];

        $scenario->run(static function (ClockInterface $clock) use (&$clocks): ManageableStorageInterface {
            $clocks[] = $clock;

            return new InMemoryStorage();
        });

        Assert::same(\count($clocks), 1);
        // the claims of that scenario are taken at +1000 s and +1060 s
        Assert::same(FarOffClock::SECONDS_AHEAD, 5_000_000);
        Assert::same($clocks[0]->now()->format('c'), '2026-02-27T20:53:20+00:00');
    }

    /**
     * @return iterable<string, array{StorageScenario|ManageableStorageScenario}>
     */
    public static function scenarioProvider(): iterable
    {
        foreach (self::all() as $name => $scenario) {
            yield $name => [$scenario];
        }
    }

    /**
     * @return array<string, array<string, string>> defect => scenario => report
     */
    private static function reports(): array
    {
        $reports = [];

        foreach (Defect::cases() as $defect) {
            $reports[$defect->name] = [];

            foreach (self::all() as $name => $scenario) {
                try {
                    $scenario->run(static fn(ClockInterface $clock): ManageableStorageInterface => new DefectiveStorage($clock, $defect));
                } catch (ContractViolationException $e) {
                    $reports[$defect->name][$name] = $e->getMessage();
                } catch (\Throwable $e) {
                    $reports[$defect->name][$name] = sprintf('%s: %s', $e::class, $e->getMessage());
                }
            }
        }

        return $reports;
    }

    /**
     * @return array<non-empty-string, StorageScenario|ManageableStorageScenario>
     */
    private static function all(): array
    {
        return [...StorageContract::scenarios(), ...StorageContract::manageableScenarios()];
    }
}
