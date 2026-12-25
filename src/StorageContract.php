<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting;

use Rasuvaeff\Outbox\ManageableStorageInterface;
use Rasuvaeff\Outbox\StorageInterface;
use Rasuvaeff\OutboxTesting\Internal\ClaimScenarios;
use Rasuvaeff\OutboxTesting\Internal\LateWorkerScenarios;
use Rasuvaeff\OutboxTesting\Internal\OperatorScenarios;
use Rasuvaeff\OutboxTesting\Internal\OutcomeScenarios;
use Rasuvaeff\OutboxTesting\Internal\WriteScenarios;

/**
 * The contract of `rasuvaeff/outbox` storages as named scenarios.
 *
 * Feed them to the data provider of any test framework: each scenario takes a
 * factory of an empty storage and throws {@see ContractViolationException}
 * when the storage answers differently from what the contract says.
 *
 * What the scenarios cannot see stays with the backend's own tests: two
 * processes claiming at once, locking, and the transaction the application
 * records in.
 *
 * @api
 */
final class StorageContract
{
    /**
     * Checks of {@see StorageInterface}: what the application and a worker rely on.
     *
     * @return array<non-empty-string, StorageScenario> keyed by scenario name
     */
    public static function scenarios(): array
    {
        $steps = [
            'a saved message is read back unchanged' => WriteScenarios::readsBackUnchanged(...),
            'ids that differ only in case are different messages' => WriteScenarios::idsDifferingInCaseAreDifferent(...),
            'saving the same id replaces the message' => WriteScenarios::replacesTheSameId(...),
            'saving a published message again makes it pending' => WriteScenarios::reRecordsPublished(...),
            'saving a claimed message again drops the claim' => WriteScenarios::saveDropsTheClaim(...),
            'a payload larger than 64 KiB is kept whole' => WriteScenarios::keepsLargePayload(...),
            'findPending lists pending messages in claim order without claiming them' => WriteScenarios::findPendingListsWithoutClaiming(...),
            'saveBatch records every message' => WriteScenarios::saveBatchRecordsEvery(...),
            'saveBatch refuses an id the storage already holds and records nothing' => WriteScenarios::saveBatchRefusesStoredId(...),
            'saveBatch refuses an id that occurs twice in the list and records nothing' => WriteScenarios::saveBatchRefusesRepeatedId(...),
            'claimReady hands out higher priority first, then the oldest' => ClaimScenarios::ordersByPriorityThenAge(...),
            'claimReady honours the limit' => ClaimScenarios::honoursLimit(...),
            'claimReady honours the type filter' => ClaimScenarios::honoursTypes(...),
            'the type filter tells apart types that differ only in case' => ClaimScenarios::typeFilterIsExact(...),
            'a claimed message is processing and is not claimed twice' => ClaimScenarios::claimsOnce(...),
            'every claim carries its own token' => ClaimScenarios::stampsEveryClaim(...),
            'claimReady skips a message still waiting for its next attempt' => ClaimScenarios::skipsBackoff(...),
            'claimReady takes the threshold of a message from its attempt count' => ClaimScenarios::choosesThresholdByAttempts(...),
            'the lowest and the highest threshold cover the attempt counts outside the map' => ClaimScenarios::thresholdsCoverCountsOutsideTheMap(...),
            'claimReady hands out a message that is out of attempts' => ClaimScenarios::handsOutExhausted(...),
            'release returns the message to pending with its attempts' => OutcomeScenarios::releaseReturnsToPending(...),
            'markFailed records the failure' => OutcomeScenarios::markFailedRecordsFailure(...),
            'markPublished acknowledges the message' => OutcomeScenarios::markPublishedAcknowledges(...),
            'markFailed without a claim fails only a pending message' => OutcomeScenarios::markFailedWithoutToken(...),
            'release needs a claimed message' => OutcomeScenarios::releaseNeedsClaim(...),
            'a worker write never creates a message' => OutcomeScenarios::neverCreates(...),
            'an outcome touches only its own message' => OutcomeScenarios::outcomeTouchesOnlyItsMessage(...),
            'markPublishedBatch acknowledges every message with its own attempts' => OutcomeScenarios::markPublishedBatchAcknowledgesEvery(...),
            'release under a lost claim changes nothing' => LateWorkerScenarios::releaseIsFenced(...),
            'markFailed under a lost claim changes nothing' => LateWorkerScenarios::markFailedIsFenced(...),
            'markPublished under a lost claim still lands' => LateWorkerScenarios::markPublishedIsNotFenced(...),
            'a published message stays published' => LateWorkerScenarios::publishedStaysPublished(...),
        ];

        $scenarios = [];

        foreach ($steps as $name => $step) {
            $scenarios[$name] = new StorageScenario($name, $step);
        }

        return $scenarios;
    }

    /**
     * Checks of {@see ManageableStorageInterface}: what an operator relies on,
     * and what a worker meets after the operator acted.
     *
     * @return array<non-empty-string, ManageableStorageScenario> keyed by scenario name
     */
    public static function manageableScenarios(): array
    {
        $steps = [
            'stats counts messages by status' => OperatorScenarios::statsCountsByStatus(...),
            'findFailed lists failed messages in claim order' => OperatorScenarios::findFailedLists(...),
            'requeue returns a failed message to pending' => OperatorScenarios::requeueReturnsFailed(...),
            'requeue leaves a message that is not failed' => OperatorScenarios::requeueLeavesOthers(...),
            'findStaleClaims lists claims older than the threshold' => OperatorScenarios::findStaleClaimsLists(...),
            'releaseStaleClaims returns stale claims to pending without spending an attempt' => OperatorScenarios::releaseStaleClaimsReturnsToPending(...),
            'a worker whose claim was released as stale cannot release or fail' => OperatorScenarios::staleWorkerIsFenced(...),
            'deleteByStatus deletes one status, optionally by age' => OperatorScenarios::deleteByStatusDeletes(...),
            'deleteByAggregate deletes the messages of the given aggregates' => OperatorScenarios::deleteByAggregateDeletes(...),
            'deleteByAggregate tells apart aggregates and types that differ only in case' => OperatorScenarios::deleteByAggregateIsExact(...),
            'a message erased while claimed does not come back' => OperatorScenarios::erasedStaysErased(...),
        ];

        $scenarios = [];

        foreach ($steps as $name => $step) {
            $scenarios[$name] = new ManageableStorageScenario($name, $step);
        }

        return $scenarios;
    }
}
