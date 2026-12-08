<?php

use Illuminate\Support\Facades\Event;
use Milepost\Events\RunUpdated;
use Milepost\Models\Run;

/**
 * @return array<int, RunUpdated>
 */
function broadcastUpdates(?string $reason = null): array
{
    return Event::dispatched(RunUpdated::class)
        ->map(fn (array $arguments) => $arguments[0])
        ->filter(fn (RunUpdated $event) => $reason === null || $event->reason === $reason)
        ->values()
        ->all();
}

beforeEach(function () {
    Event::fake([RunUpdated::class]);
});

it('does not broadcast while broadcasting is off', function () {
    $run = Run::start('Import', total: 2);
    $run->advance();
    $run->complete();

    Event::assertNotDispatched(RunUpdated::class);
});

it('broadcasts every state change', function () {
    config()->set('milepost.broadcasting.enabled', true);

    $run = Run::start('Import', total: 2);
    $run->complete();

    $statuses = collect(broadcastUpdates('status'))->map(fn (RunUpdated $event) => $event->payload['status'])->all();

    expect($statuses)->toBe(['running', 'completed']);
});

it('broadcasts progress, limited by the progress interval', function () {
    config()->set('milepost.broadcasting.enabled', true);
    config()->set('milepost.broadcasting.progress_interval', 3600);

    $run = Run::start('Import', total: 5);

    foreach (range(1, 5) as $ignored) {
        $run->advance();
    }

    expect(broadcastUpdates('progress'))->toHaveCount(0);

    config()->set('milepost.broadcasting.progress_interval', 0);

    foreach (range(1, 3) as $ignored) {
        $run->advance();
    }

    expect(broadcastUpdates('progress'))->toHaveCount(3);
});

it('carries the current numbers in the payload', function () {
    config()->set('milepost.broadcasting.enabled', true);
    config()->set('milepost.broadcasting.progress_interval', 0);

    $run = Run::start('Import', total: 4);
    $run->advance();
    $run->advance();

    $last = collect(broadcastUpdates('progress'))->last();

    expect($last->runId)->toBe($run->id)
        ->and($last->payload['processed'])->toBe(2)
        ->and($last->payload['percentage'])->toBe(50.0);
});

it('broadcasts buffered progress when the buffer is written', function () {
    config()->set('milepost.broadcasting.enabled', true);
    config()->set('milepost.broadcasting.progress_interval', 0);

    $run = Run::start('Import', total: 10)->buffered(every: 3, seconds: 3600);

    $run->advance();
    $run->advance();

    expect(broadcastUpdates('progress'))->toHaveCount(0);

    $run->advance();

    expect(broadcastUpdates('progress'))->toHaveCount(1)
        ->and(broadcastUpdates('progress')[0]->payload['processed'])->toBe(3);
});

it('describes the broadcast', function () {
    config()->set('milepost.broadcasting.queue', 'broadcasts');

    $event = new RunUpdated('abc', ['status' => 'running'], 'status');

    expect($event->broadcastOn()[0]->name)->toBe('private-milepost.runs.abc')
        ->and($event->broadcastAs())->toBe('milepost.run.updated')
        ->and($event->broadcastWith())->toBe(['status' => 'running', 'reason' => 'status'])
        ->and($event->broadcastQueue())->toBe('broadcasts');
});
