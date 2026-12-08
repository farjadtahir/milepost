<?php

use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Milepost\Enums\RunStatus;
use Milepost\Facades\Milepost;
use Milepost\Models\Run;
use Milepost\Tests\Fixtures\BatchRowJob;

it('tracks a batch as a parent run with one child run per job', function () {
    $batch = Milepost::trackBatch(
        Bus::batch([new BatchRowJob('a'), new BatchRowJob('b')]),
        'Import batch',
    )->dispatch();

    $parent = Milepost::runForBatch($batch);

    expect($parent)->not->toBeNull()
        ->and($parent->type)->toBe('batch')
        ->and($parent->name)->toBe('Import batch')
        ->and($parent->status)->toBe(RunStatus::Completed)
        ->and($parent->total)->toBe(2)
        ->and($parent->processed_count)->toBe(2)
        ->and($parent->children()->count())->toBe(2)
        ->and($parent->children()->where('status', RunStatus::Completed->value)->count())->toBe(2)
        ->and($parent->rollup()->percentage)->toBe(100.0);
});

it('finds the run from a batch id', function () {
    $batch = Milepost::trackBatch(Bus::batch([new BatchRowJob('a')]), 'Import batch')->dispatch();

    expect(Milepost::runForBatch($batch->id)?->name)->toBe('Import batch');
});

it('has no run for a batch that is not tracked', function () {
    $batch = Bus::batch([new BatchRowJob('a')])->dispatch();

    expect(Milepost::runForBatch($batch))->toBeNull()
        ->and(Run::query()->sole()->parent_id)->toBeNull();
});

it('cancels the run when the batch was cancelled', function () {
    $run = Run::start('Batch', type: 'batch', begin: false);

    $batch = Mockery::mock(Batch::class);
    $batch->shouldReceive('cancelled')->andReturn(true);

    Milepost::finishBatch($run->id, $batch);

    expect($run->fresh()->status)->toBe(RunStatus::Cancelled);
});

it('fails the run when jobs in the batch failed', function () {
    $run = Run::start('Batch', type: 'batch', begin: false);

    $batch = Mockery::mock(Batch::class);
    $batch->shouldReceive('cancelled')->andReturn(false);
    $batch->failedJobs = 2;
    $batch->totalJobs = 5;

    Milepost::finishBatch($run->id, $batch);

    $fresh = $run->fresh();

    expect($fresh->status)->toBe(RunStatus::Failed)
        ->and($fresh->last_error)->toBe('2 of 5 jobs in the batch failed.');
});

it('completes the run when the batch finished cleanly', function () {
    $run = Run::start('Batch', type: 'batch', begin: false);

    $batch = Mockery::mock(Batch::class);
    $batch->shouldReceive('cancelled')->andReturn(false);
    $batch->failedJobs = 0;
    $batch->totalJobs = 3;

    Milepost::finishBatch($run->id, $batch);

    expect($run->fresh()->status)->toBe(RunStatus::Completed);
});

it('ignores a batch whose run is gone', function () {
    $batch = Mockery::mock(Batch::class);

    expect(fn () => Milepost::finishBatch('missing', $batch))->not->toThrow(Throwable::class);
});
