<?php

namespace Milepost\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Milepost\Models\Run;
use Throwable;

class ReconcileCommand extends Command
{
    protected $signature = 'milepost:reconcile {--after= : Seconds without a heartbeat before a running run counts as stalled}';

    protected $description = 'Flag running runs that went quiet as stalled, and fail runs whose queued job has already failed';

    protected ?string $failedJobsConnection = null;

    protected ?string $failedJobsTable = null;

    public function handle(): int
    {
        $after = $this->option('after');
        $after = is_numeric($after) ? (int) $after : (int) config('milepost.stale_after', 600);

        $this->locateFailedJobsTable();

        $stalled = 0;
        $failed = 0;

        // Running runs that stopped reporting.
        Run::query()->stale($after)->chunkById(200, function (Collection $runs) use (&$stalled, &$failed): void {
            foreach ($runs as $run) {
                if ($this->jobHasFailed($run)) {
                    $run->fail('The queue marked the job as failed.');
                    $failed += $run->isFailed() ? 1 : 0;

                    continue;
                }

                $run->markStalled();
                $stalled += $run->isStalled() ? 1 : 0;
            }
        });

        // Stalled runs whose job has failed since they were flagged.
        Run::query()->stalled()->whereNotNull('job_uuid')->chunkById(200, function (Collection $runs) use (&$failed): void {
            foreach ($runs as $run) {
                if ($this->jobHasFailed($run)) {
                    $run->fail('The queue marked the job as failed.');
                    $failed += $run->isFailed() ? 1 : 0;
                }
            }
        });

        $this->components->info("Flagged {$stalled} run(s) as stalled and failed {$failed} run(s) whose job failed.");

        return self::SUCCESS;
    }

    /**
     * Find the failed jobs table, when this application stores failed jobs in
     * the database with a uuid column.
     */
    protected function locateFailedJobsTable(): void
    {
        $driver = config('queue.failed.driver');

        if (! in_array($driver, ['database', 'database-uuids'], true)) {
            return;
        }

        $connection = config('queue.failed.database') ?? config('database.default');
        $table = config('queue.failed.table', 'failed_jobs');

        if (! is_string($connection) || ! is_string($table)) {
            return;
        }

        try {
            $schema = Schema::connection($connection);

            if ($schema->hasTable($table) && $schema->hasColumn($table, 'uuid')) {
                $this->failedJobsConnection = $connection;
                $this->failedJobsTable = $table;
            }
        } catch (Throwable) {
            // An unreachable failed jobs store must not stop stalled detection.
        }
    }

    protected function jobHasFailed(Run $run): bool
    {
        if ($run->job_uuid === null || $this->failedJobsTable === null) {
            return false;
        }

        return DB::connection($this->failedJobsConnection)
            ->table($this->failedJobsTable)
            ->where('uuid', $run->job_uuid)
            ->exists();
    }
}
