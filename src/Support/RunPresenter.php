<?php

namespace Milepost\Support;

use Milepost\Models\Run;

/**
 * Turns a run into the plain array used by the JSON API, broadcasts,
 * notifications and the Blade component.
 */
final class RunPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function present(Run $run): array
    {
        $payload = [
            'id' => (string) $run->getKey(),
            'name' => $run->name,
            'type' => $run->type,
            'status' => $run->status->value,
            'finished' => $run->isFinished(),
            'percentage' => $run->percentage(),
            'total' => $run->total,
            'processed' => $run->processed_count,
            'failed' => $run->failed_count,
            'skipped' => $run->skipped_count,
            'pending' => $run->pendingItems(),
            'items_per_second' => $run->itemsPerSecond(),
            'seconds_remaining' => $run->estimatedSecondsRemaining(),
            'started_at' => $run->started_at?->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
            'duration' => $run->durationInSeconds(),
            'error' => config('milepost.api.expose_errors') ? $run->last_error : null,
        ];

        if ($run->children()->exists()) {
            $rollup = $run->rollup();

            $payload['rollup'] = [
                'runs' => $rollup->runs,
                'finished_runs' => $rollup->finishedRuns,
                'total' => $rollup->total,
                'processed' => $rollup->processed,
                'failed' => $rollup->failed,
                'skipped' => $rollup->skipped,
                'percentage' => $rollup->percentage,
                'finished' => $rollup->isFinished(),
            ];
        }

        return $payload;
    }
}
