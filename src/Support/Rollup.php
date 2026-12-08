<?php

namespace Milepost\Support;

/**
 * Progress of a run and all of its descendants, counted over the runs that do
 * the actual work: the ones without children.
 */
final readonly class Rollup
{
    public function __construct(
        public int $runs,
        public int $finishedRuns,
        public ?int $total,
        public int $processed,
        public int $failed,
        public int $skipped,
        public ?float $percentage,
    ) {}

    public function handled(): int
    {
        return $this->processed + $this->failed + $this->skipped;
    }

    public function pending(): ?int
    {
        return $this->total === null ? null : max(0, $this->total - $this->handled());
    }

    /**
     * Whether every run in the tree has ended.
     */
    public function isFinished(): bool
    {
        return $this->finishedRuns === $this->runs;
    }
}
