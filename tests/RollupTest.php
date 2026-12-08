<?php

use Milepost\Models\Run;

it('adds up the runs that do the work', function () {
    $parent = Run::start('Parent', begin: false);

    $a = Run::start('A', total: 10, parent: $parent);
    $a->advance(by: 5);

    $b = Run::start('B', total: 10, parent: $parent);
    $b->advance(by: 10);
    $b->complete();

    $rollup = $parent->rollup();

    expect($rollup->runs)->toBe(3)
        ->and($rollup->finishedRuns)->toBe(1)
        ->and($rollup->total)->toBe(20)
        ->and($rollup->processed)->toBe(15)
        ->and($rollup->handled())->toBe(15)
        ->and($rollup->pending())->toBe(5)
        ->and($rollup->percentage)->toBe(75.0)
        ->and($rollup->isFinished())->toBeFalse();
});

it('does not count the counters of a run that only groups other runs', function () {
    $parent = Run::start('Parent', total: 2, begin: false);

    $child = Run::start('Child', total: 4, parent: $parent);
    $child->advance(by: 4);
    $child->complete();

    // The parent now counts one finished child, but that is not extra work.
    expect($parent->fresh()->processed_count)->toBe(1)
        ->and($parent->rollup()->processed)->toBe(4)
        ->and($parent->rollup()->total)->toBe(4);
});

it('includes grandchildren', function () {
    $root = Run::start('Root', begin: false);
    $middle = Run::start('Middle', parent: $root, begin: false);
    $deep = Run::start('Deep', total: 4, parent: $middle);
    $deep->advance(by: 1);
    $side = Run::start('Side', total: 6, parent: $root);
    $side->advance(by: 5);

    $rollup = $root->rollup();

    expect($rollup->runs)->toBe(4)
        ->and($rollup->total)->toBe(10)
        ->and($rollup->processed)->toBe(6)
        ->and($rollup->percentage)->toBe(60.0);
});

it('has no percentage while a run in the tree has an unknown total', function () {
    $parent = Run::start('Parent', begin: false);
    $known = Run::start('Known', total: 5, parent: $parent);
    $unknown = Run::start('Unknown', parent: $parent);

    $known->advance(by: 5);
    $unknown->advance(by: 3);

    $rollup = $parent->rollup();

    expect($rollup->total)->toBeNull()
        ->and($rollup->percentage)->toBeNull()
        ->and($rollup->processed)->toBe(8);

    $known->complete();
    $unknown->complete();

    expect($parent->rollup()->percentage)->toBe(100.0)
        ->and($parent->rollup()->total)->toBe(8);
});

it('rolls up a run with no children as itself', function () {
    $run = Run::start('Alone', total: 4);
    $run->advance(by: 2);

    $rollup = $run->rollup();

    expect($rollup->runs)->toBe(1)
        ->and($rollup->percentage)->toBe(50.0);
});

it('is finished when every run in the tree has ended', function () {
    $parent = Run::start('Parent', begin: false);
    $child = Run::start('Child', total: 1, parent: $parent);
    $child->advance();
    $child->complete();

    expect($parent->rollup()->isFinished())->toBeFalse();

    $parent->complete();

    expect($parent->rollup()->isFinished())->toBeTrue();
});

it('only sees counts that have been written, not ones waiting in a buffer', function () {
    $parent = Run::start('Parent', begin: false);
    $child = Run::start('Child', total: 10, parent: $parent)->buffered(every: 100, seconds: 3600);
    $child->advance(by: 4);

    expect($parent->rollup()->processed)->toBe(0);

    $child->flush();

    expect($parent->rollup()->processed)->toBe(4);
});
