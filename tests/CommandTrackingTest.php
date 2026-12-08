<?php

use Illuminate\Support\Facades\Artisan;
use Milepost\Enums\RunStatus;
use Milepost\Models\Run;
use Milepost\Tests\Fixtures\FailingTrackedCommand;
use Milepost\Tests\Fixtures\ThrowingTrackedCommand;
use Milepost\Tests\Fixtures\TrackedCommand;

beforeEach(function () {
    Artisan::registerCommand(new TrackedCommand);
    Artisan::registerCommand(new FailingTrackedCommand);
    Artisan::registerCommand(new ThrowingTrackedCommand);
});

it('tracks a command that succeeds', function () {
    $this->artisan('milepost:test-tracked')->assertSuccessful();

    $run = Run::query()->sole();

    expect($run->name)->toBe('milepost:test-tracked')
        ->and($run->type)->toBe('command')
        ->and($run->total)->toBe(3)
        ->and($run->status)->toBe(RunStatus::Completed)
        ->and($run->processed_count)->toBe(3);
});

it('fails the run when the command exits with an error code', function () {
    $this->artisan('milepost:test-failing')->assertFailed();

    $run = Run::query()->sole();

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->last_error)->toBe('The command exited with code 1.')
        ->and($run->processed_count)->toBe(1);
});

it('fails the run and rethrows when the command throws', function () {
    expect(fn () => Artisan::call('milepost:test-throwing'))
        ->toThrow(RuntimeException::class, 'Command exploded');

    $run = Run::query()->sole();

    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->last_error)->toContain('Command exploded');
});

it('creates a new run for every execution', function () {
    $this->artisan('milepost:test-tracked')->assertSuccessful();
    $this->artisan('milepost:test-tracked')->assertSuccessful();

    expect(Run::query()->count())->toBe(2);
});
