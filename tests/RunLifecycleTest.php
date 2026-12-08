<?php

use Illuminate\Support\Facades\Event;
use Milepost\Enums\RunStatus;
use Milepost\Events\RunCancelled;
use Milepost\Events\RunCompleted;
use Milepost\Events\RunFailed;
use Milepost\Events\RunStarted;
use Milepost\Models\Run;

it('starts a run in the running state', function () {
    Event::fake([RunStarted::class]);

    $run = Run::start('Import contacts', total: 10);

    expect($run->status)->toBe(RunStatus::Running)
        ->and($run->name)->toBe('Import contacts')
        ->and($run->total)->toBe(10)
        ->and($run->attempts)->toBe(1)
        ->and($run->started_at)->not->toBeNull()
        ->and($run->processed_count)->toBe(0);

    Event::assertDispatched(RunStarted::class);
});

it('can create a run without starting it', function () {
    $run = Run::start('Later', begin: false);

    expect($run->status)->toBe(RunStatus::Pending)
        ->and($run->started_at)->toBeNull();
});

it('advances counters and reports a percentage', function () {
    $run = Run::start('Import', total: 4);

    $run->advance();
    $run->advance(by: 2);
    $run->missed('bad row');

    $fresh = $run->fresh();

    expect($fresh->processed_count)->toBe(3)
        ->and($fresh->failed_count)->toBe(1)
        ->and($fresh->handledItems())->toBe(4)
        ->and($fresh->pendingItems())->toBe(0)
        ->and($fresh->percentage())->toBe(100.0)
        ->and($fresh->hasFailures())->toBeTrue()
        ->and($run->processed_count)->toBe(3);
});

it('counts skipped items', function () {
    $run = Run::start('Import', total: 2);

    $run->skip();
    $run->advance();

    expect($run->fresh()->skipped_count)->toBe(1)
        ->and($run->fresh()->percentage())->toBe(100.0);
});

it('has no percentage while the total is unknown, then 100 when completed', function () {
    $run = Run::start('Cursor backfill');

    $run->advance(by: 5);

    expect($run->percentage())->toBeNull()
        ->and($run->pendingItems())->toBeNull();

    $run->complete();

    expect($run->percentage())->toBe(100.0)
        ->and($run->total)->toBe(5);
});

it('handles an empty run', function () {
    $run = Run::start('Nothing to do', total: 0);

    expect($run->percentage())->toBe(0.0);

    $run->complete();

    expect($run->percentage())->toBe(100.0);
});

it('completes a run and dispatches an event', function () {
    Event::fake([RunCompleted::class]);

    $run = Run::start('Import', total: 1);
    $run->advance();
    $run->complete();

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->isFinished())->toBeTrue();

    Event::assertDispatched(RunCompleted::class);
});

it('fails a run and stores the error', function () {
    Event::fake([RunFailed::class]);

    $run = Run::start('Import');
    $run->fail(new RuntimeException('Disk full'));

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->last_error)->toContain('RuntimeException')
        ->and($run->last_error)->toContain('Disk full');

    Event::assertDispatched(RunFailed::class);
});

it('never overwrites a final state', function () {
    $cancelled = Run::start('A');
    $cancelled->cancel();
    $cancelled->complete();
    $cancelled->fail('late');

    $completed = Run::start('B');
    $completed->complete();
    $completed->fail('late');
    $completed->cancel();

    expect($cancelled->fresh()->status)->toBe(RunStatus::Cancelled)
        ->and($completed->fresh()->status)->toBe(RunStatus::Completed);
});

it('does not let a stale copy of a run overwrite a newer state', function () {
    $run = Run::start('Import');
    $stale = Run::query()->find($run->id);

    $run->cancel();
    $stale->complete();

    expect(Run::query()->find($run->id)->status)->toBe(RunStatus::Cancelled);
});

it('cancels a run and dispatches an event', function () {
    Event::fake([RunCancelled::class]);

    $run = Run::start('Import');
    $run->cancel();

    expect($run->status)->toBe(RunStatus::Cancelled);

    Event::assertDispatched(RunCancelled::class);
});

it('cancels at once when a run that has not started is asked to cancel', function () {
    $run = Run::start('Later', begin: false);
    $run->requestCancel();

    expect($run->status)->toBe(RunStatus::Cancelled);
});

it('pauses and resumes a running run', function () {
    $run = Run::start('Import');

    $run->pause();
    expect($run->status)->toBe(RunStatus::Paused);

    $run->resume();
    expect($run->status)->toBe(RunStatus::Running);
});

it('restarts a run and clears counters, ledger and checkpoint', function () {
    $run = Run::start('Import', total: 3);
    $run->advance('a');
    $run->missed('bad', 'b');
    $run->saveCheckpoint(['cursor' => 2]);
    $run->fail('stopped');

    $run->restart();

    expect($run->status)->toBe(RunStatus::Pending)
        ->and($run->processed_count)->toBe(0)
        ->and($run->failed_count)->toBe(0)
        ->and($run->checkpoint)->toBeNull()
        ->and($run->last_error)->toBeNull()
        ->and($run->items()->count())->toBe(0);

    $run->begin();

    expect($run->status)->toBe(RunStatus::Running);
});

it('only restarts when the run has failed using restartIfFailed', function () {
    $run = Run::start('Import');
    $run->advance();

    $run->restartIfFailed();
    expect($run->fresh()->processed_count)->toBe(1);

    $run->fail('boom');
    $run->restartIfFailed();
    expect($run->fresh()->processed_count)->toBe(0);
});

it('saves and reads back a checkpoint', function () {
    $run = Run::start('Import');

    $run->saveCheckpoint(['cursor' => 'abc', 'page' => 7]);

    expect($run->fresh()->checkpoint)->toEqual(['cursor' => 'abc', 'page' => 7]);
});

it('updates the total', function () {
    $run = Run::start('Import');

    $run->setTotal(50);

    expect($run->fresh()->total)->toBe(50);
});

it('filters runs with scopes', function () {
    $active = Run::start('Active');
    $done = Run::start('Done');
    $done->complete();
    $broken = Run::start('Broken');
    $broken->fail('x');
    $stopped = Run::start('Stopped');
    $stopped->cancel();

    expect(Run::query()->active()->pluck('id')->all())->toBe([$active->id])
        ->and(Run::query()->completed()->pluck('id')->all())->toBe([$done->id])
        ->and(Run::query()->failed()->pluck('id')->all())->toBe([$broken->id])
        ->and(Run::query()->cancelled()->pluck('id')->all())->toBe([$stopped->id])
        ->and(Run::query()->finished()->count())->toBe(3);
});

it('supports parent and child runs', function () {
    $parent = Run::start('Parent', begin: false);
    $child = Run::start('Child', parent: $parent);

    expect($child->parent->id)->toBe($parent->id)
        ->and($parent->children()->count())->toBe(1);
});
