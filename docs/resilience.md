# Resilience: stalled runs, buffering and pruning

## Detecting stalled runs

Every progress call, checkpoint and `heartbeat()` refreshes the run's heartbeat. If a running run stays quiet for longer than `milepost.stale_after` seconds (600 by default), `milepost:reconcile` flags it as `stalled` and dispatches `RunStalled`.

```bash
php artisan milepost:reconcile
php artisan milepost:reconcile --after=120
```

Schedule it:

```php
Schedule::command('milepost:reconcile')->everyMinute();
Schedule::command('milepost:prune')->daily();
```

Flagging a run as stalled is a guess, not a verdict. If the work was only busy with one long step, the next progress call, checkpoint or heartbeat moves the run back to running with no action from you. A stalled run can still complete or fail normally. Set `stale_after` above the longest time your work can go without reporting, or call `heartbeat()` inside long steps.

The command also looks at your failed jobs table (when failed jobs are stored in the database with a uuid column). A quiet or stalled run whose queued job is listed there is marked as failed, which repairs a missed failure event.

## Buffered writes

By default every `advance()` is one database update. For very large loops, hold the increments in memory and write them in batches:

```php
$run = Run::start('Backfill', total: 1_000_000)->buffered(every: 500, seconds: 2);

foreach ($rows as $row) {
    $row->backfill();
    $run->advance();
}

$run->complete(); // writes anything still waiting
```

Counts are written when `every` calls have piled up or `seconds` have passed since the last write, whichever comes first. The model in memory always shows the latest counts. Other readers see them after the next write.

Things to know:

* Keyed calls always write at once, because the ledger has to answer whether the key was new.
* Every state change (complete, fail, cancel, pause and so on), checkpoint and heartbeat writes waiting counts first. You can also call `$run->flush()`.
* If the process dies, counts that were still waiting are lost. Choose a batch size you are happy to redo.
* The time check runs when you call `advance()`, so a loop that stops calling it does not flush on its own.

Use `$run->unbuffered()` to go back to writing every call.

## Pruning

```bash
php artisan milepost:prune
php artisan milepost:prune --days=7
```

Schedule it to keep the tables small, as shown under Detecting stalled runs.

[Back to the documentation index](README.md)
