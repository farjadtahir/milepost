<?php

use Illuminate\Support\Facades\DB;
use Milepost\Models\Run;

/**
 * Throughput benchmarks. They are skipped in a normal test run. Start them with
 * `composer bench`, and set MILEPOST_BENCH_ITEMS to change the number of items.
 *
 * They use the in memory SQLite database of the test suite, so the time shows
 * the cost in PHP and the query count shows the cost in the database. Time
 * against your own database engine before you draw conclusions.
 */
function benchmarkItems(): int
{
    return (int) (getenv('MILEPOST_BENCH_ITEMS') ?: 10000);
}

function benchmarkSkipped(): bool
{
    return ! getenv('MILEPOST_BENCH');
}

function benchmarkRun(string $label, Closure $work): void
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $started = hrtime(true);
    $work();
    $seconds = (hrtime(true) - $started) / 1_000_000_000;

    $queries = count(DB::getQueryLog());

    DB::disableQueryLog();

    fwrite(STDOUT, sprintf(
        "\n  %-34s %8d items %9.3f s %9d queries %8.3f queries per item\n",
        $label,
        benchmarkItems(),
        $seconds,
        $queries,
        $queries / benchmarkItems(),
    ));
}

it('benchmarks keyless advance', function () {
    $run = Run::start('Keyless', total: benchmarkItems());

    benchmarkRun('advance(), one write per call', function () use ($run) {
        for ($i = 0; $i < benchmarkItems(); $i++) {
            $run->advance();
        }
    });

    expect($run->fresh()->processed_count)->toBe(benchmarkItems());
})->skip(benchmarkSkipped(), 'Run with composer bench.');

it('benchmarks buffered advance', function () {
    $run = Run::start('Buffered', total: benchmarkItems())->buffered(every: 500, seconds: 3600);

    benchmarkRun('advance(), buffered every 500', function () use ($run) {
        for ($i = 0; $i < benchmarkItems(); $i++) {
            $run->advance();
        }

        $run->flush();
    });

    expect($run->fresh()->processed_count)->toBe(benchmarkItems());
})->skip(benchmarkSkipped(), 'Run with composer bench.');

it('benchmarks keyed advance', function () {
    $run = Run::start('Keyed', total: benchmarkItems());

    benchmarkRun('advance($key), first pass', function () use ($run) {
        for ($i = 0; $i < benchmarkItems(); $i++) {
            $run->advance((string) $i);
        }
    });

    benchmarkRun('advance($key), repeated keys', function () use ($run) {
        for ($i = 0; $i < benchmarkItems(); $i++) {
            $run->advance((string) $i);
        }
    });

    expect($run->fresh()->processed_count)->toBe(benchmarkItems());
})->skip(benchmarkSkipped(), 'Run with composer bench.');

it('benchmarks the stop check', function () {
    config()->set('milepost.stop_check_interval', 1.0);

    $run = Run::start('Stop check', total: benchmarkItems());

    benchmarkRun('shouldStop(), interval 1 second', function () use ($run) {
        for ($i = 0; $i < benchmarkItems(); $i++) {
            $run->shouldStop();
        }
    });

    expect($run->shouldStop())->toBeFalse();
})->skip(benchmarkSkipped(), 'Run with composer bench.');
