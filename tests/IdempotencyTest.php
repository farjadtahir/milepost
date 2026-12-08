<?php

use Milepost\Enums\ItemStatus;
use Milepost\Models\Run;

it('counts a keyed item only once', function () {
    $run = Run::start('Import', total: 2);

    expect($run->advance('row-1'))->toBeTrue()
        ->and($run->advance('row-1'))->toBeFalse()
        ->and($run->advance('row-1'))->toBeFalse();

    expect($run->fresh()->processed_count)->toBe(1)
        ->and($run->items()->count())->toBe(1);
});

it('does not count the same failure twice', function () {
    $run = Run::start('Import');

    expect($run->missed('bad', 'row-1'))->toBeTrue()
        ->and($run->missed('bad again', 'row-1'))->toBeFalse();

    expect($run->fresh()->failed_count)->toBe(1);
});

it('moves a failed item to processed when it later succeeds', function () {
    $run = Run::start('Import', total: 1);

    $run->missed('timeout', 'row-1');
    expect($run->fresh()->failed_count)->toBe(1);

    expect($run->advance('row-1'))->toBeTrue();

    $fresh = $run->fresh();

    expect($fresh->failed_count)->toBe(0)
        ->and($fresh->processed_count)->toBe(1)
        ->and($run->items()->first()->status)->toBe(ItemStatus::Completed)
        ->and($run->items()->first()->error)->toBeNull();
});

it('does not turn a processed item into a failure', function () {
    $run = Run::start('Import');

    $run->advance('row-1');

    expect($run->missed('late error', 'row-1'))->toBeFalse();
    expect($run->fresh()->processed_count)->toBe(1)
        ->and($run->fresh()->failed_count)->toBe(0);
});

it('stores the failure reason and metadata in the ledger', function () {
    $run = Run::start('Import');

    $run->missed(new RuntimeException('Bad email'), 'row-9', ['line' => 9]);

    $item = $run->items()->first();

    expect($item->error)->toBe('RuntimeException: Bad email')
        ->and($item->metadata)->toBe(['line' => 9]);
});

it('keeps counters correct when two copies of the same run record progress', function () {
    $run = Run::start('Import', total: 10);
    $copyA = Run::query()->find($run->id);
    $copyB = Run::query()->find($run->id);

    $copyA->advance(by: 3);
    $copyB->advance(by: 4);

    expect($run->fresh()->processed_count)->toBe(7);
});

it('does not use the ledger for keyless advances', function () {
    $run = Run::start('Import');

    $run->advance();
    $run->advance();

    expect($run->items()->count())->toBe(0)
        ->and($run->fresh()->processed_count)->toBe(2);
});
