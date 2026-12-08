# Benchmarks

This package ships a small benchmark you can run yourself. It does not ship numbers, because numbers from my machine would say little about yours.

## Running it

```bash
composer bench
MILEPOST_BENCH_ITEMS=50000 composer bench
```

It prints, for each case, the time and the number of database queries:

| Case | What it shows |
| --- | --- |
| `advance()` | One write per call, the default. |
| `advance()` buffered | Counts held in memory and written every 500 calls. |
| `advance($key)`, first pass | Keyed calls, which also write the ledger. |
| `advance($key)`, repeated keys | A retry that reaches the same items again. It must not change the counts. |
| `shouldStop()` | The throttled cancel check, which should cost almost no queries. |

The benchmark also asserts that the final counts are right, so a fast but wrong result fails.

In a normal `composer test` the benchmarks are skipped.

## Reading the results

The test suite uses an in memory SQLite database. The time therefore shows the cost in PHP, and the query count shows the cost in your database. The query count is the number to trust across machines. Time it against the same engine you use in production before you decide anything.

## Comparing with another package

Compare like with like. Keyed calls do more work than keyless ones, because they keep a ledger so that retries are safe, so compare keyless with keyless and keyed with keyed. Use a scratch Laravel application with the same database engine for both packages, the same number of items and a warm up run first. Run each case several times and look at the median.

Wrap the loop of the package you test like this:

```php
use Illuminate\Support\Facades\DB;

$queries = 0;
DB::listen(function () use (&$queries) {
    $queries++;
});

$started = hrtime(true);

// the loop that records progress with the package under test

$seconds = (hrtime(true) - $started) / 1_000_000_000;

echo "{$queries} queries in {$seconds} seconds\n";
```

[Back to the documentation index](README.md)
