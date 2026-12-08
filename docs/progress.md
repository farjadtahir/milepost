# Recording and reading progress

## Recording progress

| Method | What it does |
| --- | --- |
| `advance($key = null, $by = 1)` | One item processed. |
| `skip($key = null, $by = 1)` | One item skipped. |
| `missed($reason, $key = null, $metadata = [])` | One item failed. The run keeps going. |
| `setTotal($total)` | Change the expected number of items. |
| `saveCheckpoint($data)` | Save a cursor or other small state. Read it from `$run->checkpoint`. |
| `heartbeat()` | Say the work is alive without recording an item. |

Without a key, a call is a plain atomic counter increment and nothing is written to the ledger. With a key, the item is written to the ledger first and a repeat of the same key is ignored. A keyed call always counts as exactly one item, and returns whether it changed the counters. A failed item that later succeeds with the same key moves from failed to processed.

Keyless calls are not retry safe. If your job can be retried, use keys.

## Reading progress

```php
$run->percentage();     // 0 to 100, or null while the total is unknown
$run->handledItems();   // processed + failed + skipped
$run->pendingItems();   // null while the total is unknown
$run->hasFailures();
$run->durationInSeconds();

$run->isRunning();
$run->isCompleted();
$run->isFailed();
$run->isCancelled();
$run->isPaused();
```

When no total was given, `percentage()` returns null until the run completes, then 100, and the total is set to the number of items handled.

## Estimating time remaining

```php
$run->itemsPerSecond();             // average speed since the run started
$run->estimatedSecondsRemaining();  // seconds left at that speed
$run->estimatedFinishAt();          // a Carbon time
```

The estimate is the average speed since the run started, so it settles as the run goes on. Time spent paused counts as time spent working. The remaining time is only available for a running run with a known total, and the methods return null until something has been handled.

## Models that own runs

```php
use Milepost\Concerns\HasRuns;

class Account extends Model
{
    use HasRuns;
}

$account->runs;
$account->latestRun;
```

## Query scopes

```php
Run::active();
Run::finished();
Run::completed();
Run::failed();
Run::cancelled();
Run::paused();
Run::stalled();
Run::stale();        // running, but quiet for longer than milepost.stale_after
Run::stale(120);     // or for your own number of seconds
```

[Back to the documentation index](README.md)
