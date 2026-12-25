<?php

declare(strict_types=1);

namespace Rasuvaeff\OutboxTesting\Tests\Support;

/**
 * One way {@see DefectiveStorage} breaks the contract.
 */
enum Defect
{
    case SaveDropsAggregate;
    case SaveClampsPriority;
    case SaveBatchRejectsEmpty;
    case FindIgnoresStatus;
    case ClaimHandsOutPendingCopy;
    case ClaimTakesProcessing;
    case ClaimTakesPublished;
    case ClaimTakesFailed;
    case ReleasePublished;
    case ReleaseSettlesWholeClaim;
    case MarkFailedSettlesWholeClaim;
    case MarkFailedTokenlessFailsEveryPending;
    case MarkPublishedSettlesWholeClaim;
    case ReleaseRefusedStillWrites;
    case MarkFailedRefusedStillWrites;
    case MarkFailedTokenlessAnyStatus;
    case RequeueRefusedStillWrites;
    case RequeueTakesProcessing;
    case StatsFailedPhantom;
    case StatsHidesPublished;
    case StaleNeverFinds;
    case StaleIgnoresThreshold;
    case FindStaleReleases;
    case ReleaseStaleReleasesAll;
    case DeleteByStatusIgnoresStatus;
    case DeleteByAggregateCountsOnly;
    case SaveKeepsFirst;
    case SaveKeepsPublished;
    case SaveKeepsClaim;
    case SaveTruncatesPayload;
    case SaveBatchRecordsFirstOnly;
    case SaveBatchReplacesStored;
    case SaveBatchKeepsLastOfRepeated;
    case SaveBatchThrowsDriverError;
    case SaveBatchRecordsBeforeChecking;
    case SaveBatchReplacesThenThrows;
    case ReadExposesToken;
    case FindClaims;
    case FindIgnoresTypes;
    case FindIgnoresLimit;
    case FindIgnoresPriority;
    case ClaimIgnoresPriority;
    case ClaimNewestFirst;
    case ClaimIgnoresLimit;
    case ClaimIgnoresTypes;
    case ClaimLeavesPending;
    case ClaimWithoutToken;
    case ClaimReusesToken;
    case ClaimIgnoresBackoff;
    case ClaimBackoffExclusive;
    case ClaimTakesTheFirstThreshold;
    case ClaimTakesTheLastThreshold;
    case ClaimReadsMapByPosition;
    case ClaimBelowLowestKeyIsReady;
    case ClaimEmptyMapHoldsBack;
    case ClaimKeysAreExactCounts;
    case ClaimStampedByOwnClock;
    case ClaimSkipsExhausted;
    case ReleaseDropsAttempts;
    case ReleaseRefuses;
    case ReleaseUnclaimed;
    case ReleaseInserts;
    case ReleaseUnfenced;
    case MarkFailedDropsAttempts;
    case MarkFailedRefuses;
    case MarkFailedAnyStatus;
    case MarkFailedInserts;
    case MarkFailedUnfenced;
    case MarkPublishedDropsAttempts;
    case MarkPublishedInserts;
    case MarkPublishedFenced;
    case MarkPublishedBatchSharesAttempts;
    case MarkPublishedBatchInserts;
    case MarkPublishedBatchIgnoresEmpty;
    case StatsCountsProcessingAsPending;
    case StatsOldestOfAll;
    case RequeueKeepsAttempts;
    case RequeueAnyStatus;
    case RequeueInserts;
    case StaleInclusive;
    case StaleIgnoresLimit;
    case ReleaseStaleSpendsAttempt;
    case DeleteByStatusInclusive;
    case DeleteByStatusIgnoresAge;
    case DeleteByAggregateIgnoresTypes;
    case DeleteByAggregateEmptyDeletesAll;
    case DeleteByAggregateKeepsClaimed;
    case IdsIgnoreCase;
    case FindTypesIgnoreCase;
    case ClaimTypesIgnoreCase;
    case DeleteByAggregateIgnoresCase;
    case DeleteByAggregateTypesIgnoreCase;
}
