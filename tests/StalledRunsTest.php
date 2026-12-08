<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Milepost\Enums\RunStatus;
use Milepost\Events\RunStalled;
use Milepost\Models\Run;

function quietFor(Run $run, int $seconds): void
{
    Run::query()->whereKey($run->id)->update(['heartbeat_at' => now()->subSeconds($seconds)]);
}

function recordFailedJob(string $uuid): void
{
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid,
        'connection' => 'database',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'Something broke',
        'failed_at' => now(),
    ]);
}

it('selects only running runs that have gone quiet', function () {
    $quiet = Run::start('Quiet');
    quietFor($quiet, 3600);

    $busy = Run::start('Busy');

    $paused = Run::start('Paused');
    $paused->pause();
    quietFor($paused, 3600);

    $done = Run::start('Done');
    $done->complete();
    quietFor($done, 3600);

    expect(Run::query()->stale()->pluck('id')->all())->toBe([$quiet->id])
        ->and(Run::query()->stale(7200)->count())->toBe(0)
        ->and($busy->fresh()->status)->toBe(RunStatus::Running);
});

it('flags quiet running runs as stalled', function () {
    Event::fake([RunStalled::class]);

    $quiet = Run::start('Quiet');
    quietFor($quiet, 3600);

    $busy = Run::start('Busy');

    $this->artisan('milepost:reconcile')->assertSuccessful();

    expect($quiet->fresh()->status)->toBe(RunStatus::Stalled)
        ->and($busy->fresh()->status)->toBe(RunStatus::Running);

    Event::assertDispatchedTimes(RunStalled::class, 1);
});

it('uses the after option to decide what counts as quiet', function () {
    $run = Run::start('Import');
    quietFor($run, 120);

    $this->artisan('milepost:reconcile')->assertSuccessful();
    expect($run->fresh()->status)->toBe(RunStatus::Running);

    $this->artisan('milepost:reconcile', ['--after' => 60])->assertSuccessful();
    expect($run->fresh()->status)->toBe(RunStatus::Stalled);
});

it('moves a stalled run back to running when the work reports progress', function () {
    $run = Run::start('Import');
    $run->markStalled();

    expect($run->status)->toBe(RunStatus::Stalled);

    Run::query()->find($run->id)->advance();

    expect($run->fresh()->status)->toBe(RunStatus::Running);
});

it('moves a stalled run back to running on a heartbeat', function () {
    $run = Run::start('Import');
    $run->markStalled();

    Run::query()->find($run->id)->heartbeat();

    expect($run->fresh()->status)->toBe(RunStatus::Running);
});

it('moves a stalled run back to running when a checkpoint is saved', function () {
    $run = Run::start('Import');
    $run->markStalled();

    Run::query()->find($run->id)->saveCheckpoint(['cursor' => 1]);

    expect($run->fresh()->status)->toBe(RunStatus::Running);
});

it('does not revive a run that has already finished', function () {
    $run = Run::start('Import');
    $run->fail('boom');

    Run::query()->find($run->id)->advance();

    expect($run->fresh()->status)->toBe(RunStatus::Failed);
});

it('lets a stalled run complete or fail', function () {
    $completes = Run::start('A');
    $completes->markStalled();
    $completes->complete();

    $fails = Run::start('B');
    $fails->markStalled();
    $fails->fail('gave up');

    expect($completes->status)->toBe(RunStatus::Completed)
        ->and($fails->status)->toBe(RunStatus::Failed);
});

it('fails a quiet run whose queued job is in the failed jobs table', function () {
    config([
        'queue.failed.driver' => 'database-uuids',
        'queue.failed.database' => 'testing',
        'queue.failed.table' => 'failed_jobs',
    ]);

    $run = Run::start('Job', jobUuid: 'uuid-1');
    quietFor($run, 3600);
    recordFailedJob('uuid-1');

    $other = Run::start('Other job', jobUuid: 'uuid-2');
    quietFor($other, 3600);

    $this->artisan('milepost:reconcile')->assertSuccessful();

    expect($run->fresh()->status)->toBe(RunStatus::Failed)
        ->and($run->fresh()->last_error)->toContain('failed')
        ->and($other->fresh()->status)->toBe(RunStatus::Stalled);
});

it('fails an already stalled run once its job shows up as failed', function () {
    config([
        'queue.failed.driver' => 'database-uuids',
        'queue.failed.database' => 'testing',
        'queue.failed.table' => 'failed_jobs',
    ]);

    $run = Run::start('Job', jobUuid: 'uuid-3');
    $run->markStalled();

    recordFailedJob('uuid-3');

    $this->artisan('milepost:reconcile')->assertSuccessful();

    expect($run->fresh()->status)->toBe(RunStatus::Failed);
});

it('skips the failed jobs check when failed jobs are not stored in the database', function () {
    config(['queue.failed.driver' => 'null']);

    $run = Run::start('Job', jobUuid: 'uuid-4');
    quietFor($run, 3600);
    recordFailedJob('uuid-4');

    $this->artisan('milepost:reconcile')->assertSuccessful();

    expect($run->fresh()->status)->toBe(RunStatus::Stalled);
});

it('still flags stalled runs when the failed jobs store cannot be reached', function () {
    config([
        'queue.failed.driver' => 'database-uuids',
        'queue.failed.database' => 'a_connection_that_does_not_exist',
    ]);

    $run = Run::start('Job', jobUuid: 'uuid-5');
    quietFor($run, 3600);

    $this->artisan('milepost:reconcile')->assertSuccessful();

    expect($run->fresh()->status)->toBe(RunStatus::Stalled);
});
