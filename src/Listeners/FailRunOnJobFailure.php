<?php

namespace Milepost\Listeners;

use Illuminate\Queue\Events\JobFailed;
use Milepost\Contracts\TracksRun;
use Milepost\Models\Run;
use Throwable;

/**
 * Marks the run of a queued job as failed when the queue gives up on the job.
 * This also covers failures that happen before or after the job middleware ran.
 */
class FailRunOnJobFailure
{
    public function handle(JobFailed $event): void
    {
        try {
            $command = $event->job->payload()['data']['commandName'] ?? null;

            if (! is_string($command) || ! is_a($command, TracksRun::class, true)) {
                return;
            }

            $uuid = $event->job->uuid();

            if (! is_string($uuid)) {
                return;
            }

            Run::query()->where('job_uuid', $uuid)->first()?->fail($event->exception);
        } catch (Throwable $exception) {
            // Tracking must never break the way your application handles failed jobs.
            report($exception);
        }
    }
}
