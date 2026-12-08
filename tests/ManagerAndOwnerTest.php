<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Milepost\Enums\RunStatus;
use Milepost\Exceptions\RunCancelledException;
use Milepost\Facades\Milepost;
use Milepost\Models\Run;
use Milepost\Tests\Fixtures\Invoice;

it('tracks a callback and completes the run', function () {
    $result = Milepost::track(function (Run $run) {
        $run->advance();
        $run->advance();

        return 'done';
    }, name: 'Closure work', total: 2);

    $run = Run::query()->sole();

    expect($result)->toBe('done')
        ->and($run->status)->toBe(RunStatus::Completed)
        ->and($run->processed_count)->toBe(2);
});

it('fails the run and rethrows when a tracked callback throws', function () {
    expect(fn () => Milepost::track(function () {
        throw new LogicException('nope');
    }, name: 'Closure work'))->toThrow(LogicException::class, 'nope');

    expect(Run::query()->sole()->status)->toBe(RunStatus::Failed);
});

it('cancels the run when a tracked callback throws RunCancelledException', function () {
    $result = Milepost::track(function (Run $run) {
        throw new RunCancelledException($run);
    }, name: 'Closure work');

    expect($result)->toBeNull()
        ->and(Run::query()->sole()->status)->toBe(RunStatus::Cancelled);
});

it('finds a run by id', function () {
    $run = Milepost::start('Find me');

    expect(Milepost::find($run->id)?->name)->toBe('Find me')
        ->and(Milepost::find('missing'))->toBeNull();
});

it('lets a model own runs', function () {
    Schema::create('invoices', function (Blueprint $table) {
        $table->id();
        $table->timestamps();
    });

    $invoice = Invoice::create();

    $first = Milepost::start('First export', owner: $invoice);
    $second = Milepost::start('Second export', owner: $invoice);

    expect($invoice->runs()->count())->toBe(2)
        ->and($invoice->latestRun->id)->toBe($second->id)
        ->and($first->owner->is($invoice))->toBeTrue();
});
