<?php

namespace Milepost;

use Closure;
use Illuminate\Bus\Batch;
use Illuminate\Bus\PendingBatch;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Bus;
use Milepost\Contracts\TracksRun;
use Milepost\Exceptions\RunCancelledException;
use Milepost\Models\Run;
use Milepost\Support\FinishBatchRun;
use Throwable;

class Milepost
{
    /**
     * The batch option that links a batch to its run.
     */
    public const BATCH_OPTION = 'milepost_run_id';

    /**
     * @var (Closure(?Authenticatable, Run, string): bool)|null
     */
    protected ?Closure $authorizer = null;

    /**
     * Start a run by hand.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function start(
        string $name,
        ?int $total = null,
        ?Model $owner = null,
        array $metadata = [],
        ?string $type = null,
        ?Run $parent = null,
    ): Run {
        return Run::start($name, $total, $owner, $metadata, $type, $parent);
    }

    /**
     * Run a callback inside a run. The run completes when the callback returns,
     * fails if it throws (the exception is rethrown), and is cancelled if the
     * callback throws RunCancelledException.
     *
     * @param  Closure(Run): mixed  $callback
     * @param  array<string, mixed>  $metadata
     */
    public function track(
        Closure $callback,
        string $name,
        ?int $total = null,
        ?Model $owner = null,
        array $metadata = [],
        ?string $type = null,
        ?Run $parent = null,
    ): mixed {
        $run = $this->start($name, $total, $owner, $metadata, $type, $parent);

        try {
            $result = $callback($run);
        } catch (RunCancelledException) {
            $run->cancel();

            return null;
        } catch (Throwable $exception) {
            $run->fail($exception);

            throw $exception;
        }

        $run->complete();

        return $result;
    }

    /**
     * Track a job batch as one parent run. Every job in the batch that
     * implements TracksRun becomes a child run, and the parent counts the
     * finished jobs. The parent ends when the batch ends: cancelled if the
     * batch was cancelled, failed if any job failed, completed otherwise.
     *
     * The parent total is the number of TracksRun jobs the batch holds now.
     * Jobs added to the batch later still count, and the percentage stops at 100.
     *
     * Returns the same pending batch so you can keep chaining.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function trackBatch(PendingBatch $batch, string $name, ?Model $owner = null, array $metadata = []): PendingBatch
    {
        $tracked = $batch->jobs->filter(fn (mixed $job): bool => $job instanceof TracksRun)->count();

        $run = Run::start(
            name: $name,
            total: $tracked > 0 ? $tracked : null,
            owner: $owner,
            metadata: $metadata,
            type: 'batch',
            begin: false,
        );

        return $batch
            ->withOption(self::BATCH_OPTION, (string) $run->getKey())
            ->finally(new FinishBatchRun((string) $run->getKey()));
    }

    /**
     * The run that tracks a batch, given the batch or its id.
     */
    public function runForBatch(Batch|string $batch): ?Run
    {
        $batch = is_string($batch) ? Bus::findBatch($batch) : $batch;

        $id = $batch?->options[self::BATCH_OPTION] ?? null;

        return is_string($id) ? Run::query()->find($id) : null;
    }

    /**
     * End the run of a batch that has finished. Called by the batch callback.
     */
    public function finishBatch(string $runId, Batch $batch): void
    {
        $run = Run::query()->find($runId);

        if ($run === null) {
            return;
        }

        if ($batch->cancelled()) {
            $run->cancel();
        } elseif ($batch->failedJobs > 0) {
            $run->fail("{$batch->failedJobs} of {$batch->totalJobs} jobs in the batch failed.");
        } else {
            $run->complete();
        }
    }

    public function find(string $id): ?Run
    {
        return Run::query()->find($id);
    }

    /**
     * Decide who may see and cancel runs through the JSON API and the private
     * broadcast channel. The callback receives the user (or null), the run and
     * the ability, either "view" or "cancel", and returns a boolean. Pass null to
     * go back to the default, which allows only the owner of a run.
     *
     * @param  (Closure(?Authenticatable, Run, string): bool)|null  $callback
     */
    public function authorizeUsing(?Closure $callback): void
    {
        $this->authorizer = $callback;
    }

    /**
     * Whether the user may do the ability ("view" or "cancel") on the run. Use
     * this in routes/channels.php to authorize the private broadcast channel.
     */
    public function authorizes(?Authenticatable $user, Run|string $run, string $ability = 'view'): bool
    {
        $run = is_string($run) ? Run::query()->find($run) : $run;

        if ($run === null) {
            return false;
        }

        if ($this->authorizer !== null) {
            return (bool) ($this->authorizer)($user, $run, $ability);
        }

        return $user instanceof Model
            && $run->owner_type !== null
            && $run->owner_type === $user->getMorphClass()
            && (string) $run->owner_id === (string) $user->getKey();
    }
}
