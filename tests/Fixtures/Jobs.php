<?php

namespace Milepost\Tests\Fixtures;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Milepost\Concerns\InteractsWithRun;
use Milepost\Contracts\TracksRun;
use RuntimeException;

class ImportRowsJob implements ShouldQueue, TracksRun
{
    use Dispatchable, InteractsWithQueue, InteractsWithRun, Queueable;

    public function runName(): string
    {
        return 'Import rows';
    }

    public function runTotal(): ?int
    {
        return 3;
    }

    public function handle(): void
    {
        foreach (['a', 'b', 'c'] as $row) {
            $this->run()->advance($row);
        }
    }
}

class AlwaysFailingJob implements ShouldQueue, TracksRun
{
    use Dispatchable, InteractsWithQueue, InteractsWithRun, Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        $this->run()->advance('first');

        throw new RuntimeException('Import exploded');
    }
}

class FlakyJob implements ShouldQueue, TracksRun
{
    use Dispatchable, InteractsWithQueue, InteractsWithRun, Queueable;

    public int $tries = 3;

    public int $backoff = 0;

    public function handle(): void
    {
        // Keyed, so counting the same row on the retry changes nothing.
        $this->run()->advance('row-1');

        if ($this->attempts() < 2) {
            throw new RuntimeException('Temporary failure');
        }

        $this->run()->advance('row-2');
    }
}

class CancellableJob implements ShouldQueue, TracksRun
{
    use Dispatchable, InteractsWithQueue, InteractsWithRun, Queueable;

    public function handle(): void
    {
        $this->run()->advance('one');
        $this->run()->requestCancel();

        foreach (['two', 'three'] as $row) {
            $this->run()->throwIfCancelled();
            $this->run()->advance($row);
        }
    }
}

class UnboundRunJob implements ShouldQueue, TracksRun
{
    use Dispatchable, InteractsWithQueue, InteractsWithRun, Queueable;

    public function handle(): void
    {
        $this->run()->advance();
    }
}

class BatchRowJob implements ShouldQueue, TracksRun
{
    use Batchable, Dispatchable, InteractsWithQueue, InteractsWithRun, Queueable;

    public function __construct(public string $row) {}

    public function runName(): string
    {
        return 'Row '.$this->row;
    }

    public function runTotal(): ?int
    {
        return 1;
    }

    public function handle(): void
    {
        $this->run()->advance($this->row);
    }
}
