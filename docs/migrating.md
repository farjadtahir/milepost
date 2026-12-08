# Migrating from DirectoryTree Progress

This guide is for projects that use `directorytree/progress` today. It is based on the public README of that package as it reads today. I have not read its source or its database schema, so check each line against the version you have installed.

## The short version

The two packages are close in shape: a `TracksRun` interface, an `InteractsWithRun` trait, a `HasRuns` trait, a run model with the same lifecycle names, and a ledger of items. Most of the move is a change of imports and a few renamed members. The tables are separate, so you can run both packages side by side and move one job at a time.

## Steps

1. Install Milepost and run its migration. It creates `milepost_runs` and `milepost_run_items`, so nothing clashes with the tables of Progress.
2. Move one job or command at a time. Change the imports, then the calls in the table below.
3. Leave existing Progress rows alone. They keep working for as long as the package stays installed.
4. When the last job has moved, remove Progress. Old runs are not copied over, see below.

## Names that map directly

| Progress | Milepost |
| --- | --- |
| `TracksRun` interface | `Milepost\Contracts\TracksRun` |
| `InteractsWithRun` trait | `Milepost\Concerns\InteractsWithRun` |
| `HasRuns` trait, `runs` relation | `Milepost\Concerns\HasRuns`, `runs` relation, plus `latestRun` |
| `Run::start()`, `begin()` | `Run::start()`, `begin()` |
| `advance()` | `advance($key = null, $by = 1)` |
| `missed()` | `missed($reason, $key = null, $metadata = [])` |
| `complete()`, `fail($exception)`, `cancel()` | the same |
| `restart()`, `restartIfFailed()` | the same |
| `percentage()`, `pendingItems()`, `hasFailures()` | the same |
| `isFinished()`, `isCompleted()`, `isCancelled()`, `isFailed()` | the same, plus `isRunning()`, `isPaused()`, `isStalled()`, `isPending()` |
| `active()`, `completed()`, `failed()`, `cancelled()` scopes | the same, plus `finished()`, `paused()`, `stalled()`, `stale()` |

## Names that change

| Progress | Milepost |
| --- | --- |
| `$this->run->advance()` inside a job | `$this->run()->advance()` |
| `totalItems()` | the `$run->total` attribute |
| `processedItems()` | the `$run->processed_count` attribute |
| `failedItems()` | the `$run->failed_count` attribute |
| `record(item: ..., count: ...)` | `advance($key, $by)` for a success, `missed($reason, $key)` for a failure, `skip($key)` for a skip |
| `RunItemStatus` enum | `Milepost\Enums\ItemStatus`, which also has `Skipped` |
| `RunStatus` enum | `Milepost\Enums\RunStatus`, which adds `Paused` and `Stalled` |

## Behavior that differs

* **Keys.** In Milepost the first argument of `advance()` is an item key. Recording the same key again is ignored, so a retried job does not double count. Without a key a call is a plain counter increment and is not retry safe.
* **When the run is created.** Progress can create the run when the job is dispatched, and lets you customize it with `createRun()`. Milepost creates the run when the job starts. A job that is queued but has not reached a worker has no run yet.
* **Retries.** A retry of the same queued job reuses the same run, matched by the queue job uuid.
* **Batches.** Progress shares one run across the jobs of a batch. Milepost gives the batch one parent run and every tracked job its own child run, and `rollup()` adds the tree up. The jobs report to the parent, so the parent counts finished jobs, not rows.
* **Totals.** The percentage of a parent run means children finished. Use `$run->rollup()->percentage` for the progress of the real work.
* **Run type.** Milepost stores `type` as a plain string. If you use a backed enum for it, pass `$enum->value`.

## Not in Milepost

* The `RestartFailedRun` and `SkipIfRunFinished` job middleware. Milepost never changes a finished run on a retry, because final states are final. If you dispatch a job again after it failed, it gets a new run, and you can call `restartIfFailed()` yourself when you want to reuse the old one.
* The `withFakeBatch()` testing helper. See the testing page for how to assert on runs instead.
* An importer for old runs. I have not seen the Progress schema, so I will not guess at a mapping. If you need history, write a one off query that copies the columns you care about into `milepost_runs`, and keep the old tables for reference.

## What you gain

Cooperative cancel and pause, stalled run detection, retry safe keys, buffered writes, time remaining, parent and child rollups, Artisan and scheduler tracking, a JSON API with signed URLs, a Blade progress bar, broadcasting and notifications. See the comparison page for the full list.

[Back to the documentation index](README.md)
