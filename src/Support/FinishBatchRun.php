<?php

namespace Milepost\Support;

use Illuminate\Bus\Batch;
use Milepost\Milepost;
use Throwable;

/**
 * Batch callback that ends the run which tracks a batch. Registered by
 * Milepost::trackBatch(). It is a plain invokable object so the queue can
 * serialize it with the batch.
 */
class FinishBatchRun
{
    public function __construct(public string $runId) {}

    public function __invoke(Batch $batch, ?Throwable $exception = null): void
    {
        app(Milepost::class)->finishBatch($this->runId, $batch);
    }
}
