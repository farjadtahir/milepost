<?php

use Milepost\Models\Run;
use Milepost\Models\RunItem;

it('removes old finished runs and their ledger entries', function () {
    $old = Run::start('Old');
    $old->advance('a');
    $old->complete();
    Run::query()->whereKey($old->id)->update(['finished_at' => now()->subDays(40)]);

    $recent = Run::start('Recent');
    $recent->advance('b');
    $recent->complete();

    $stillRunning = Run::start('Active');
    Run::query()->whereKey($stillRunning->id)->update(['created_at' => now()->subDays(90)]);

    $this->artisan('milepost:prune')->assertSuccessful();

    expect(Run::query()->pluck('name')->sort()->values()->all())->toBe(['Active', 'Recent'])
        ->and(RunItem::query()->count())->toBe(1);
});

it('accepts a custom number of days', function () {
    $run = Run::start('Yesterday');
    $run->complete();
    Run::query()->whereKey($run->id)->update(['finished_at' => now()->subDays(2)]);

    $this->artisan('milepost:prune', ['--days' => 1])->assertSuccessful();

    expect(Run::query()->count())->toBe(0);
});
