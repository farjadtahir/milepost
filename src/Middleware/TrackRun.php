<?php

namespace Milepost\Middleware;

use Closure;
use Milepost\Exceptions\RunCancelledException;
use Milepost\Milepost;
use Milepost\Models\Run;
use Throwable;

/**
 * Creates (or finds, on a retry) the run for a queued job, binds it to the
 * job, and records the outcome.
 *
 * Retries of the same queued job reuse the same run, matched by the queue job
 * uuid. Combine that with keyed advance() calls and a retry cannot double count.
 */
class TrackRun
{
    public function handle(object $job, Closure $next): mixed
    {
        $queueJob = $job->job ?? null;
        $uuid = $queueJob?->uuid();

        $run = $this->resolveRun($job, is_string($uuid) ? $uuid : null);

        // The first child of a tracked batch starts the batch run.
        if ($run->parent_id !== null) {
            Run::query()->find($run->parent_id)?->begin();
        }

        if (method_exists($job, 'bindRun')) {
            $job->bindRun($run);
        }

        try {
            $result = $next($job);
        } catch (RunCancelledException) {
            $run->cancel();

            return null;
        } catch (Throwable $exception) {
            // The queue may retry. If this was the final attempt the JobFailed
            // listener turns the run into a failed one.
            $run->markRetrying($exception);

            throw $exception;
        }

        // The job released itself back onto the queue, so it will run again.
        if ($queueJob !== null && $queueJob->isReleased()) {
            $run->markRetrying();

            return $result;
        }

        $run->complete();

        return $result;
    }

    protected function resolveRun(object $job, ?string $uuid): Run
    {
        $run = $uuid === null ? null : Run::query()->where('job_uuid', $uuid)->first();

        if ($run === null) {
            return Run::start(
                name: $this->call($job, 'runName') ?? class_basename($job),
                total: $this->call($job, 'runTotal'),
                owner: $this->call($job, 'runOwner'),
                metadata: $this->call($job, 'runMetadata') ?? [],
                type: 'job',
                parent: $this->resolveBatchRun($job),
                jobUuid: $uuid,
            );
        }

        // A manual retry of a failed job starts the run again from zero.
        return $run->restartIfFailed()->begin();
    }

    /**
     * The run that tracks the batch this job belongs to, if any.
     */
    protected function resolveBatchRun(object $job): ?Run
    {
        if (! method_exists($job, 'batch')) {
            return null;
        }

        $id = $job->batch()?->options[Milepost::BATCH_OPTION] ?? null;

        return is_string($id) ? Run::query()->find($id) : null;
    }

    protected function call(object $job, string $method): mixed
    {
        return method_exists($job, $method) ? $job->{$method}() : null;
    }
}
