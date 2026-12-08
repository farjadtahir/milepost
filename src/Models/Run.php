<?php

namespace Milepost\Models;

use DateInterval;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Milepost\Enums\ItemStatus;
use Milepost\Enums\RunStatus;
use Milepost\Events\RunCancelled;
use Milepost\Events\RunCompleted;
use Milepost\Events\RunFailed;
use Milepost\Events\RunStalled;
use Milepost\Events\RunStarted;
use Milepost\Events\RunUpdated;
use Milepost\Exceptions\RunCancelledException;
use Milepost\Support\Rollup;
use Milepost\Support\RunPresenter;
use Throwable;

/**
 * @property string $id
 * @property string $name
 * @property string|null $type
 * @property RunStatus $status
 * @property string|null $owner_type
 * @property string|int|null $owner_id
 * @property string|null $parent_id
 * @property string|null $job_uuid
 * @property int|null $total
 * @property int $processed_count
 * @property int $failed_count
 * @property int $skipped_count
 * @property int $attempts
 * @property mixed $checkpoint
 * @property array<string, mixed>|null $metadata
 * @property string|null $last_error
 * @property Carbon|null $heartbeat_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $cancel_requested_at
 *
 * @method static Builder<static> active()
 * @method static Builder<static> finished()
 * @method static Builder<static> completed()
 * @method static Builder<static> failed()
 * @method static Builder<static> cancelled()
 * @method static Builder<static> paused()
 * @method static Builder<static> stalled()
 * @method static Builder<static> stale(?int $seconds = null)
 */
class Run extends Model
{
    use HasUlids;

    protected $guarded = [];

    /**
     * Throttle state for shouldStop(). Not persisted.
     */
    protected ?float $lastStopCheck = null;

    protected ?string $stopState = null;

    /**
     * Counter increments waiting to be written. See buffered(). Not persisted.
     *
     * @var array<string, int>
     */
    protected array $buffer = [];

    protected int $bufferedCalls = 0;

    protected ?int $bufferEvery = null;

    protected float $bufferSeconds = 0.0;

    protected ?float $lastFlush = null;

    protected ?float $lastAnnounce = null;

    public function getTable(): string
    {
        return config('milepost.tables.runs', 'milepost_runs');
    }

    public function getConnectionName(): ?string
    {
        return config('milepost.connection') ?? parent::getConnectionName();
    }

    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'total' => 'integer',
            'processed_count' => 'integer',
            'failed_count' => 'integer',
            'skipped_count' => 'integer',
            'attempts' => 'integer',
            'checkpoint' => 'array',
            'metadata' => 'array',
            'heartbeat_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'cancel_requested_at' => 'datetime',
        ];
    }

    // ---------------------------------------------------------------------
    // Creating runs
    // ---------------------------------------------------------------------

    /**
     * Create a run and, by default, start it.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function start(
        string $name,
        ?int $total = null,
        ?Model $owner = null,
        array $metadata = [],
        ?string $type = null,
        ?self $parent = null,
        ?string $jobUuid = null,
        bool $begin = true,
    ): static {
        $run = static::query()->create([
            'name' => $name,
            'type' => $type,
            'status' => RunStatus::Pending->value,
            'owner_type' => $owner?->getMorphClass(),
            'owner_id' => $owner?->getKey(),
            'parent_id' => $parent?->getKey(),
            'job_uuid' => $jobUuid,
            'total' => $total,
            'processed_count' => 0,
            'failed_count' => 0,
            'skipped_count' => 0,
            'attempts' => 0,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);

        return $begin ? $run->begin() : $run;
    }

    // ---------------------------------------------------------------------
    // Relationships
    // ---------------------------------------------------------------------

    /**
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<static, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    /**
     * @return HasMany<static, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    /**
     * @return HasMany<RunItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(RunItem::class, 'run_id');
    }

    // ---------------------------------------------------------------------
    // Scopes
    // ---------------------------------------------------------------------

    /**
     * @param  Builder<static>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', RunStatus::values(RunStatus::active()));
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeFinished(Builder $query): void
    {
        $query->whereIn('status', RunStatus::values(RunStatus::finished()));
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeCompleted(Builder $query): void
    {
        $query->where('status', RunStatus::Completed->value);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeFailed(Builder $query): void
    {
        $query->where('status', RunStatus::Failed->value);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeCancelled(Builder $query): void
    {
        $query->where('status', RunStatus::Cancelled->value);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopePaused(Builder $query): void
    {
        $query->where('status', RunStatus::Paused->value);
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeStalled(Builder $query): void
    {
        $query->where('status', RunStatus::Stalled->value);
    }

    /**
     * Running runs that have not reported a heartbeat for the given number of
     * seconds (milepost.stale_after by default).
     *
     * @param  Builder<static>  $query
     */
    public function scopeStale(Builder $query, ?int $seconds = null): void
    {
        $cutoff = now()->subSeconds($seconds ?? (int) config('milepost.stale_after', 600));

        $query->where('status', RunStatus::Running->value)
            ->where(function (Builder $query) use ($cutoff): void {
                $query->where('heartbeat_at', '<', $cutoff)
                    ->orWhere(function (Builder $query) use ($cutoff): void {
                        $query->whereNull('heartbeat_at')->where('started_at', '<', $cutoff);
                    });
            });
    }

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Move a pending or stalled run to running. Safe to call again on a retry.
     */
    public function begin(): static
    {
        $firstStart = $this->started_at === null;

        $moved = $this->transition(RunStatus::Running, [RunStatus::Pending, RunStatus::Stalled], [
            'started_at' => $this->started_at ?? now(),
            'heartbeat_at' => now(),
            'finished_at' => null,
            'attempts' => DB::raw('attempts + 1'),
        ]);

        if ($moved && $firstStart) {
            event(new RunStarted($this));
        }

        return $this;
    }

    /**
     * Mark the run as completed. A run that is paused, cancelled or already
     * finished is left alone, so a late write can never overwrite a final state.
     */
    public function complete(): static
    {
        $values = [
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ];

        if ($this->total === null) {
            $values['total'] = DB::raw('processed_count + failed_count + skipped_count');
        }

        $moved = $this->transition(
            RunStatus::Completed,
            [RunStatus::Pending, RunStatus::Running, RunStatus::Stalled],
            $values,
        );

        if ($moved) {
            event(new RunCompleted($this));
            $this->reportToParent();
        }

        return $this;
    }

    /**
     * Mark the run as failed.
     */
    public function fail(Throwable|string|null $reason = null): static
    {
        $moved = $this->transition(RunStatus::Failed, RunStatus::active(), [
            'last_error' => $this->errorMessage($reason),
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ]);

        if ($moved) {
            event(new RunFailed($this));
            $this->reportToParent();
        }

        return $this;
    }

    /**
     * Put a running run back to pending after an attempt failed but the queue
     * will try again. The error is kept so it can be shown while waiting.
     */
    public function markRetrying(Throwable|string|null $reason = null): static
    {
        $this->transition(RunStatus::Pending, [RunStatus::Running], [
            'last_error' => $this->errorMessage($reason),
            'heartbeat_at' => now(),
        ]);

        return $this;
    }

    /**
     * Flag a running run as stalled: it has gone quiet and may have died. The
     * next progress, heartbeat or checkpoint from the work moves it back to
     * running, so a wrong guess heals itself.
     */
    public function markStalled(): static
    {
        if ($this->transition(RunStatus::Stalled, [RunStatus::Running])) {
            event(new RunStalled($this));
        }

        return $this;
    }

    /**
     * Cancel the run immediately.
     */
    public function cancel(): static
    {
        $moved = $this->transition(RunStatus::Cancelled, RunStatus::active(), [
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ]);

        if ($moved) {
            event(new RunCancelled($this));
            $this->reportToParent();
        }

        return $this;
    }

    /**
     * Ask a running run to stop. The work notices through shouldStop() or
     * throwIfCancelled(). A run that has not started yet is cancelled at once.
     */
    public function requestCancel(): static
    {
        if ($this->status === RunStatus::Pending) {
            return $this->cancel();
        }

        $this->flush();

        static::query()
            ->whereKey($this->getKey())
            ->whereIn('status', RunStatus::values(RunStatus::active()))
            ->whereNull('cancel_requested_at')
            ->update(['cancel_requested_at' => now()]);

        return $this->refresh();
    }

    /**
     * Ask a running run to pause. The work notices through shouldStop().
     */
    public function pause(): static
    {
        $this->transition(RunStatus::Paused, [RunStatus::Running]);

        return $this;
    }

    /**
     * Move a paused run back to running.
     */
    public function resume(): static
    {
        $this->transition(RunStatus::Running, [RunStatus::Paused], [
            'heartbeat_at' => now(),
        ]);

        return $this;
    }

    /**
     * Reset the run to its initial state: counters, ledger and checkpoint are
     * cleared. This does not undo side effects your work already caused.
     */
    public function restart(): static
    {
        // Counts that were waiting to be written belong to the old attempt.
        $this->buffer = [];
        $this->bufferedCalls = 0;

        $this->getConnection()->transaction(function (): void {
            RunItem::query()->where('run_id', $this->getKey())->delete();

            static::query()->whereKey($this->getKey())->update([
                'status' => RunStatus::Pending->value,
                'processed_count' => 0,
                'failed_count' => 0,
                'skipped_count' => 0,
                'checkpoint' => null,
                'last_error' => null,
                'started_at' => null,
                'finished_at' => null,
                'heartbeat_at' => null,
                'cancel_requested_at' => null,
            ]);
        });

        $this->lastStopCheck = null;
        $this->stopState = null;

        return $this->refresh();
    }

    /**
     * Restart the run only when it has failed.
     */
    public function restartIfFailed(): static
    {
        return $this->status === RunStatus::Failed ? $this->restart() : $this;
    }

    // ---------------------------------------------------------------------
    // Recording progress
    // ---------------------------------------------------------------------

    /**
     * Record one processed item.
     *
     * Without a key this is a plain atomic counter increment. With a key the
     * item is written to the ledger first, so recording the same key again
     * (for example on a queue retry) is ignored. Returns whether the call
     * changed the counters.
     */
    public function advance(?string $key = null, int $by = 1): bool
    {
        return $this->record(ItemStatus::Completed, $key, $by);
    }

    /**
     * Record one skipped item.
     */
    public function skip(?string $key = null, int $by = 1): bool
    {
        return $this->record(ItemStatus::Skipped, $key, $by);
    }

    /**
     * Record one failed item. The run keeps going.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function missed(Throwable|string $reason, ?string $key = null, array $metadata = [], int $by = 1): bool
    {
        return $this->record(ItemStatus::Failed, $key, $by, $this->errorMessage($reason), $metadata);
    }

    /**
     * Change the expected number of items.
     */
    public function setTotal(?int $total): static
    {
        static::query()->whereKey($this->getKey())->update(['total' => $total]);

        $this->setAttribute('total', $total);
        $this->syncOriginalAttribute('total');

        return $this;
    }

    /**
     * Store a cursor or any small piece of state so the work can continue from
     * here later. Read it back with the checkpoint attribute.
     */
    public function saveCheckpoint(mixed $data): static
    {
        // Write waiting counts first so the checkpoint and the counters agree.
        $this->flush();

        static::query()->whereKey($this->getKey())->update([
            'checkpoint' => json_encode($data),
            'heartbeat_at' => now(),
            'status' => $this->revivalValue(),
        ]);

        $this->setAttribute('checkpoint', $data);
        $this->syncOriginalAttribute('checkpoint');

        return $this;
    }

    /**
     * Tell Milepost the work is still alive without recording an item. A
     * stalled run moves back to running.
     */
    public function heartbeat(): static
    {
        $this->flush();

        static::query()->whereKey($this->getKey())->update([
            'heartbeat_at' => now(),
            'status' => $this->revivalValue(),
        ]);

        return $this;
    }

    /**
     * Hold keyless counter increments in memory and write them in one query
     * when $every calls have piled up or $seconds have passed since the last
     * write, whichever comes first. This turns a million advance() calls into
     * a few thousand updates.
     *
     * Keyed calls always write at once, because the ledger must answer
     * whether the key was new. Increments still waiting when the process dies
     * are lost, so pick a size you are happy to redo. Every state change
     * (complete, fail, cancel, pause and so on), checkpoint and heartbeat
     * writes waiting counts first.
     */
    public function buffered(int $every = 100, float $seconds = 2.0): static
    {
        $this->flush();

        $this->bufferEvery = max(1, $every);
        $this->bufferSeconds = max(0.0, $seconds);
        $this->lastFlush = null;

        return $this;
    }

    /**
     * Write waiting counts and go back to writing every call.
     */
    public function unbuffered(): static
    {
        $this->flush();

        $this->bufferEvery = null;

        return $this;
    }

    /**
     * Write any counts that are waiting in the buffer.
     */
    public function flush(): static
    {
        $waiting = $this->buffer;

        // Clear first: announcing builds a rollup, which flushes again.
        $this->buffer = [];
        $this->bufferedCalls = 0;
        $this->lastFlush = microtime(true);

        if ($waiting !== []) {
            $this->incrementInDatabase($waiting);
            $this->announce('progress');
        }

        return $this;
    }

    // ---------------------------------------------------------------------
    // Cooperative stop
    // ---------------------------------------------------------------------

    /**
     * Whether the work should stop: a cancel was requested or the run was
     * paused or cancelled. The database is checked at most once per
     * milepost.stop_check_interval seconds.
     */
    public function shouldStop(): bool
    {
        $interval = (float) config('milepost.stop_check_interval', 1.0);
        $now = microtime(true);

        if ($this->lastStopCheck !== null && ($now - $this->lastStopCheck) < $interval) {
            return $this->stopState !== null;
        }

        $this->lastStopCheck = $now;

        $row = static::query()
            ->whereKey($this->getKey())
            ->first(['id', 'status', 'cancel_requested_at']);

        $this->stopState = match (true) {
            $row === null => 'cancel',
            $row->status === RunStatus::Cancelled, $row->cancel_requested_at !== null => 'cancel',
            $row->status === RunStatus::Paused => 'pause',
            default => null,
        };

        return $this->stopState !== null;
    }

    /**
     * Throw RunCancelledException when the run was cancelled. A pause does not
     * throw: check shouldStop() and return from your work instead.
     *
     * @throws RunCancelledException
     */
    public function throwIfCancelled(): void
    {
        $this->shouldStop();

        if ($this->stopState === 'cancel') {
            throw new RunCancelledException($this);
        }
    }

    // ---------------------------------------------------------------------
    // Reading state
    // ---------------------------------------------------------------------

    public function handledItems(): int
    {
        return $this->processed_count + $this->failed_count + $this->skipped_count;
    }

    public function pendingItems(): ?int
    {
        return $this->total === null ? null : max(0, $this->total - $this->handledItems());
    }

    /**
     * Percentage handled (processed, failed and skipped), from 0 to 100. Null
     * while the total is unknown, until the run completes.
     */
    public function percentage(): ?float
    {
        if ($this->total === null) {
            return $this->status === RunStatus::Completed ? 100.0 : null;
        }

        if ($this->total === 0) {
            return $this->status === RunStatus::Completed ? 100.0 : 0.0;
        }

        return min(100.0, round($this->handledItems() / $this->total * 100, 2));
    }

    public function hasFailures(): bool
    {
        return $this->failed_count > 0;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isFinished(): bool
    {
        return $this->status->isFinished();
    }

    public function isPending(): bool
    {
        return $this->status === RunStatus::Pending;
    }

    public function isRunning(): bool
    {
        return $this->status === RunStatus::Running;
    }

    public function isPaused(): bool
    {
        return $this->status === RunStatus::Paused;
    }

    public function isStalled(): bool
    {
        return $this->status === RunStatus::Stalled;
    }

    public function isCompleted(): bool
    {
        return $this->status === RunStatus::Completed;
    }

    public function isFailed(): bool
    {
        return $this->status === RunStatus::Failed;
    }

    public function isCancelled(): bool
    {
        return $this->status === RunStatus::Cancelled;
    }

    /**
     * Seconds between start and finish (or now, while still active).
     */
    public function durationInSeconds(): ?int
    {
        if ($this->started_at === null) {
            return null;
        }

        return (int) $this->started_at->diffInSeconds($this->finished_at ?? now(), true);
    }

    /**
     * Average items handled per second since the run started. Time spent paused
     * counts as time spent working. Null until something has been handled.
     */
    public function itemsPerSecond(): ?float
    {
        if ($this->started_at === null) {
            return null;
        }

        $elapsed = $this->started_at->diffInSeconds($this->finished_at ?? now(), true);

        if ($elapsed <= 0 || $this->handledItems() === 0) {
            return null;
        }

        return round($this->handledItems() / $elapsed, 4);
    }

    /**
     * Seconds left at the average speed so far. Only for a running run with a
     * known total.
     */
    public function estimatedSecondsRemaining(): ?int
    {
        $rate = $this->itemsPerSecond();

        if (! $this->isRunning() || $this->total === null || $rate === null) {
            return null;
        }

        return (int) ceil(($this->pendingItems() ?? 0) / $rate);
    }

    public function estimatedFinishAt(): ?Carbon
    {
        $seconds = $this->estimatedSecondsRemaining();

        return $seconds === null ? null : now()->addSeconds($seconds);
    }

    /**
     * The run as a plain array, the same one the JSON API and broadcasts send.
     *
     * @return array<string, mixed>
     */
    public function toProgressArray(): array
    {
        return RunPresenter::present($this);
    }

    /**
     * A signed URL that returns the progress of this run as JSON, without a
     * login. Anyone holding the link can read the progress until it expires, so
     * hand it only to people who may see this run. Null when the JSON API is
     * not enabled.
     */
    public function progressUrl(DateTimeInterface|DateInterval|int|null $expiration = null): ?string
    {
        if (! config('milepost.api.enabled') || ! Route::has('milepost.runs.signed')) {
            return null;
        }

        $expiration ??= (int) config('milepost.api.signed_ttl', 3600);

        return URL::temporarySignedRoute(
            'milepost.runs.signed',
            is_int($expiration) ? now()->addSeconds($expiration) : $expiration,
            ['run' => $this->getKey()],
        );
    }

    /**
     * Progress of this run and everything below it, counted over the runs that
     * have no children. A run that only groups other runs adds nothing of its
     * own. The percentage is null while any of those runs has an unknown total.
     */
    public function rollup(): Rollup
    {
        $this->flush();

        $columns = ['id', 'parent_id', 'status', 'total', 'processed_count', 'failed_count', 'skipped_count'];

        $root = static::query()->whereKey($this->getKey())->first($columns) ?? $this;

        /** @var array<string, static> $runs */
        $runs = [(string) $root->getKey() => $root];
        $frontier = [$root->getKey()];

        while ($frontier !== []) {
            $children = static::query()->whereIn('parent_id', $frontier)->get($columns);

            $frontier = [];

            foreach ($children as $child) {
                $key = (string) $child->getKey();

                // A run that was already seen is skipped, which also guards against loops.
                if (isset($runs[$key])) {
                    continue;
                }

                $runs[$key] = $child;
                $frontier[] = $key;
            }
        }

        $hasChildren = [];

        foreach ($runs as $run) {
            if ($run->parent_id !== null) {
                $hasChildren[$run->parent_id] = true;
            }
        }

        $total = 0;
        $unknownTotal = false;
        $processed = 0;
        $failed = 0;
        $skipped = 0;
        $finished = 0;
        $leavesCompleted = true;

        foreach ($runs as $key => $run) {
            if ($run->status->isFinished()) {
                $finished++;
            }

            if (isset($hasChildren[$key])) {
                continue;
            }

            $processed += $run->processed_count;
            $failed += $run->failed_count;
            $skipped += $run->skipped_count;

            if ($run->total === null) {
                $unknownTotal = true;
            } else {
                $total += $run->total;
            }

            if ($run->status !== RunStatus::Completed) {
                $leavesCompleted = false;
            }
        }

        $handled = $processed + $failed + $skipped;

        $percentage = match (true) {
            $unknownTotal => $leavesCompleted ? 100.0 : null,
            $total === 0 => $leavesCompleted ? 100.0 : 0.0,
            default => min(100.0, round($handled / $total * 100, 2)),
        };

        return new Rollup(
            runs: count($runs),
            finishedRuns: $finished,
            total: $unknownTotal ? null : $total,
            processed: $processed,
            failed: $failed,
            skipped: $skipped,
            percentage: $percentage,
        );
    }

    /**
     * Tell the parent run what happened to this one, once it has ended. The
     * parent counts finished children as items, keyed by this run's id so
     * reporting twice changes nothing.
     */
    public function reportToParent(): static
    {
        if ($this->parent_id === null) {
            return $this;
        }

        $parent = static::query()->find($this->parent_id);

        if ($parent === null) {
            return $this;
        }

        match (true) {
            $this->isCompleted() => $parent->advance((string) $this->getKey()),
            $this->isFailed() => $parent->missed($this->last_error ?? 'A child run failed.', (string) $this->getKey()),
            $this->isCancelled() => $parent->skip((string) $this->getKey()),
            default => null,
        };

        return $this;
    }

    // ---------------------------------------------------------------------
    // Internals
    // ---------------------------------------------------------------------

    /**
     * Move to a new status only when the run is currently in one of the allowed
     * statuses. The check and the write are one query, so concurrent writers
     * cannot overwrite a final state.
     *
     * @param  array<int, RunStatus>  $from
     * @param  array<string, mixed>  $values
     */
    protected function transition(RunStatus $to, array $from, array $values = []): bool
    {
        $this->flush();

        $affected = static::query()
            ->whereKey($this->getKey())
            ->whereIn('status', RunStatus::values($from))
            ->update(['status' => $to->value] + $values);

        if ($affected > 0) {
            $this->refresh();
            $this->announce('status', force: true);
        }

        return $affected > 0;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    protected function record(ItemStatus $status, ?string $key, int $by, ?string $error = null, array $metadata = []): bool
    {
        $column = $status->counterColumn();

        if ($key === null) {
            if ($this->bufferEvery !== null) {
                $this->holdInMemory($column, $by);
            } else {
                $this->bump([$column => $by]);
            }

            return true;
        }

        // A keyed item always counts as exactly one.
        return (bool) $this->getConnection()->transaction(function () use ($status, $key, $column, $error, $metadata): bool {
            $inserted = RunItem::query()->insertOrIgnore([[
                'run_id' => $this->getKey(),
                'item_key' => $key,
                'status' => $status->value,
                'error' => $error,
                'metadata' => $metadata === [] ? null : json_encode($metadata),
                'created_at' => now(),
                'updated_at' => now(),
            ]]);

            if ($inserted > 0) {
                $this->bump([$column => 1]);

                return true;
            }

            // A failed item that now succeeds moves from failed to processed.
            if ($status === ItemStatus::Completed) {
                $moved = RunItem::query()
                    ->where('run_id', $this->getKey())
                    ->where('item_key', $key)
                    ->where('status', ItemStatus::Failed->value)
                    ->update(['status' => ItemStatus::Completed->value, 'error' => null]);

                if ($moved > 0) {
                    $this->bump(['processed_count' => 1, 'failed_count' => -1]);

                    return true;
                }
            }

            return false;
        });
    }

    /**
     * Atomically add to counters in the database and mirror the change in memory.
     *
     * @param  array<string, int>  $increments
     */
    protected function bump(array $increments): void
    {
        $this->incrementInDatabase($increments);
        $this->mirror($increments);
        $this->announce('progress');
    }

    /**
     * Add to counters in the database in one statement. It also refreshes the
     * heartbeat and moves a stalled run back to running.
     *
     * @param  array<string, int>  $increments
     */
    protected function incrementInDatabase(array $increments): void
    {
        static::query()
            ->whereKey($this->getKey())
            ->incrementEach($increments, [
                'heartbeat_at' => now(),
                'status' => $this->revivalValue(),
            ]);
    }

    /**
     * Reflect counter changes on this model without a query.
     *
     * @param  array<string, int>  $increments
     */
    protected function mirror(array $increments): void
    {
        foreach ($increments as $column => $amount) {
            $this->setAttribute($column, ((int) $this->getAttribute($column)) + $amount);
        }

        $this->setAttribute('heartbeat_at', now());
        $this->syncOriginalAttributes([...array_keys($increments), 'heartbeat_at']);
    }

    /**
     * Hold an increment in memory, and write the buffer when it is due.
     */
    protected function holdInMemory(string $column, int $by): void
    {
        $this->buffer[$column] = ($this->buffer[$column] ?? 0) + $by;
        $this->bufferedCalls++;
        $this->lastFlush ??= microtime(true);

        $this->mirror([$column => $by]);

        $due = ($this->bufferEvery !== null && $this->bufferedCalls >= $this->bufferEvery)
            || (microtime(true) - $this->lastFlush) >= $this->bufferSeconds;

        if ($due) {
            $this->flush();
        }
    }

    /**
     * SQL that keeps every status except stalled, which becomes running. Any
     * sign of life from the work heals a run that was flagged as stalled.
     */
    protected function revivalValue(): Expression
    {
        $status = $this->getConnection()->getQueryGrammar()->wrap('status');

        return new Expression("case when {$status} = 'stalled' then 'running' else {$status} end");
    }

    /**
     * Broadcast the current state when broadcasting is on. Progress updates are
     * limited to one per milepost.broadcasting.progress_interval seconds in
     * this process. A broadcast problem must never break the work itself.
     */
    protected function announce(string $reason, bool $force = false): void
    {
        if (! config('milepost.broadcasting.enabled')) {
            return;
        }

        $now = microtime(true);
        $interval = (float) config('milepost.broadcasting.progress_interval', 1.0);

        if (! $force && $this->lastAnnounce !== null && ($now - $this->lastAnnounce) < $interval) {
            return;
        }

        $this->lastAnnounce = $now;

        try {
            event(new RunUpdated((string) $this->getKey(), RunPresenter::present($this), $reason));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    protected function errorMessage(Throwable|string|null $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $message = $reason instanceof Throwable
            ? $reason::class.': '.$reason->getMessage()
            : $reason;

        return Str::limit($message, 60000, '');
    }
}
