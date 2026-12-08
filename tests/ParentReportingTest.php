<?php

use Milepost\Enums\ItemStatus;
use Milepost\Models\Run;

it('counts a completed child as a processed item of its parent', function () {
    $parent = Run::start('Parent', total: 3);

    $child = Run::start('Child', parent: $parent);
    $child->complete();

    expect($parent->fresh()->processed_count)->toBe(1)
        ->and($parent->items()->count())->toBe(1);
});

it('counts a failed child as a failed item of its parent', function () {
    $parent = Run::start('Parent', total: 3);

    $child = Run::start('Child', parent: $parent);
    $child->fail('boom');

    $item = $parent->items()->sole();

    expect($parent->fresh()->failed_count)->toBe(1)
        ->and($item->error)->toBe('boom');
});

it('counts a cancelled child as a skipped item of its parent', function () {
    $parent = Run::start('Parent', total: 3);

    $child = Run::start('Child', parent: $parent);
    $child->cancel();

    expect($parent->fresh()->skipped_count)->toBe(1);
});

it('does not count the same child twice', function () {
    $parent = Run::start('Parent', total: 3);

    $child = Run::start('Child', parent: $parent);
    $child->complete();
    $child->reportToParent();
    $child->reportToParent();

    expect($parent->fresh()->processed_count)->toBe(1);
});

it('moves a child from failed to processed when it is restarted and completes', function () {
    $parent = Run::start('Parent', total: 1);

    $child = Run::start('Child', parent: $parent);
    $child->fail('first try');

    expect($parent->fresh()->failed_count)->toBe(1);

    $child->restart();
    $child->begin();
    $child->complete();

    $fresh = $parent->fresh();

    expect($fresh->failed_count)->toBe(0)
        ->and($fresh->processed_count)->toBe(1)
        ->and($parent->items()->sole()->status)->toBe(ItemStatus::Completed);
});

it('does nothing for a run without a parent', function () {
    $run = Run::start('Alone');
    $run->complete();

    expect($run->reportToParent())->toBe($run);
});

it('does nothing when the parent no longer exists', function () {
    $parent = Run::start('Parent');
    $child = Run::start('Child', parent: $parent);

    Run::query()->whereKey($parent->id)->delete();

    expect(fn () => $child->complete())->not->toThrow(Throwable::class);
});
