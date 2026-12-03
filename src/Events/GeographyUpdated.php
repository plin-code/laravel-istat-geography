<?php

declare(strict_types=1);

namespace PlinCode\IstatGeography\Events;

use PlinCode\IstatGeography\Services\ComparisonResult;

/**
 * Dispatched by geography:update after its changes have been committed.
 * Not dispatched on a dry run, on a rollback, or when nothing changed.
 */
final readonly class GeographyUpdated
{
    /**
     * @param  ComparisonResult  $comparison  What the update planned to change. With --force a failed step is skipped, so compare it with the counts below.
     * @param  array{regions: int, provinces: int, municipalities: int}  $added  Records actually created
     * @param  array{regions: int, provinces: int, municipalities: int}  $modified  Records actually updated
     * @param  array{regions: int, provinces: int, municipalities: int}  $suppressed  Records actually soft deleted
     * @param  array{regions: array<string, string>, provinces: array<string, string>, municipalities: array<string, string>}  $createdIds  Ids of the created records, indexed by ISTAT code
     */
    public function __construct(
        public ComparisonResult $comparison,
        public array $added,
        public array $modified,
        public array $suppressed,
        public array $createdIds,
    ) {}
}
