<?php

namespace Milepost\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Milepost\Enums\RunStatus;
use Milepost\Models\Run;
use Milepost\Models\RunItem;

class PruneCommand extends Command
{
    protected $signature = 'milepost:prune {--days= : Remove finished runs older than this many days}';

    protected $description = 'Remove finished Milepost runs, and their ledger entries, past the retention period';

    public function handle(): int
    {
        $days = $this->option('days');
        $days = is_numeric($days) ? (int) $days : (int) config('milepost.prune_after_days', 30);

        $cutoff = now()->subDays($days);
        $deleted = 0;

        Run::query()
            ->whereIn('status', RunStatus::values(RunStatus::finished()))
            ->where('finished_at', '<', $cutoff)
            ->select('id')
            ->chunkById(500, function (Collection $runs) use (&$deleted): void {
                $ids = $runs->pluck('id')->all();

                RunItem::query()->whereIn('run_id', $ids)->delete();
                $deleted += Run::query()->whereIn('id', $ids)->delete();
            });

        $this->components->info("Removed {$deleted} finished run(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
