<?php

namespace Milepost\Concerns;

use Milepost\Exceptions\RunNotBound;
use Milepost\Middleware\TrackRun;
use Milepost\Models\Run;

/**
 * Use on a queued job that implements Milepost\Contracts\TracksRun.
 *
 * The trait adds the TrackRun middleware. If your job already defines its own
 * middleware() method, add `new \Milepost\Middleware\TrackRun` to it yourself.
 */
trait InteractsWithRun
{
    protected ?Run $milepostRun = null;

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new TrackRun];
    }

    /**
     * Called by the TrackRun middleware before handle() runs.
     */
    public function bindRun(Run $run): void
    {
        $this->milepostRun = $run;
    }

    /**
     * The run for this job.
     *
     * @throws RunNotBound
     */
    public function run(): Run
    {
        return $this->milepostRun ?? throw RunNotBound::forJob($this);
    }
}
