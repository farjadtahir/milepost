<?php

use Illuminate\Support\Facades\Event;
use Milepost\Events\RunUpdated;
use Milepost\Models\Run;

it('keeps tracking when a broadcast fails', function () {
    config()->set('logging.default', 'null');
    config()->set('milepost.broadcasting.enabled', true);
    config()->set('milepost.broadcasting.progress_interval', 0);

    Event::listen(RunUpdated::class, fn () => throw new RuntimeException('broadcaster is down'));

    $run = Run::start('Import', total: 2);

    expect($run->advance())->toBeTrue()
        ->and($run->fresh()->processed_count)->toBe(1);
});
