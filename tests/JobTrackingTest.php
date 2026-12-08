<?php

use Illuminate\Support\Facades\Artisan;
use Milepost\Enums\RunStatus;
use Milepost\Exceptions\RunNotBound;
use Milepost\Models\Run;
use Milepost\Tests\Fixtures\AlwaysFailingJob;
use Milepost\Tests\Fixtures\CancellableJob;
use Milepost\Tests\Fixtures\FlakyJob;
use Milepost\Tests\Fixtures\ImportRowsJob;
use Milepost\Tests\Fixtures\UnboundRunJob;

it('tracks a queued job from start to completion', function () {
    ImportRowsJob::dispatchSync();

    $run = Run::query()->sole();

    expect($run->name)->toBe('Import rows')
        ->and($run->type)->toBe('job')
        ->and($run->total)->toBe(3)
        ->and($run->status)->toBe(RunStatus::Completed)
        ->and($run->processed_count)->toBe(3)
        ->and($run->job_uuid)->not->toBeNull();
});

it('marks the run as failed when the job fails for good', function () {
    expect(fn () => AlwaysFailingJob::dispatchSync())->toThrow(RuntimeException::class, 'Import exploded');

    $run = Run::query()->sole();

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->last_error)->toContain('Import exploded')
        ->and($run->processed_count)->toBe(1);
});

it('cancels the run when the job observes a cancel request', function () {
    CancellableJob::dispatchSync();

    $run = Run::query()->sole();

    expect($run->status)->toBe(RunStatus::Cancelled)
        ->and($run->processed_count)->toBe(1);
});

it('reuses one run and does not double count when the queue retries a job', function () {
    config(['queue.default' => 'database']);

    FlakyJob::dispatch();

    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);

    $afterFirstAttempt = Run::query()->sole();

    expect($afterFirstAttempt->status)->toBe(RunStatus::Pending)
        ->and($afterFirstAttempt->last_error)->toContain('Temporary failure')
        ->and($afterFirstAttempt->processed_count)->toBe(1);

    Artisan::call('queue:work', ['--once' => true, '--sleep' => 0]);

    $run = Run::query()->sole();

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->attempts)->toBe(2)
        ->and($run->processed_count)->toBe(2)
        ->and($run->items()->count())->toBe(2);
});

it('explains how to fix a job that is called without a bound run', function () {
    (new UnboundRunJob)->handle();
})->throws(RunNotBound::class);
