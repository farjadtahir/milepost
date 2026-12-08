# Changelog

## Unreleased

Phase 5:

* Laravel 11 is no longer supported. It reached end of life in March 2026 and Composer now blocks every 11.x release because of security advisories. Supported: Laravel 12 and 13.
* The test suite runs on MySQL, MariaDB and PostgreSQL as well as SQLite, locally with `MILEPOST_TEST_DB` and in GitHub Actions.
* Documentation moved into `docs/`: guides, testing, migrating from DirectoryTree Progress, a comparison and benchmarks.
* `composer bench` runs throughput benchmarks that report time and query counts. They are skipped in normal test runs.
* `CONTRIBUTING.md`, `SECURITY.md`, `UPGRADING.md` and `RELEASING.md`.

Phase 4:

* JSON API: `GET milepost/runs/{run}`, `POST milepost/runs/{run}/cancel` and a signed read only route. `Milepost::authorizeUsing()` and `Milepost::authorizes()` decide who may see or cancel a run.
* `Run::progressUrl()` and `Run::toProgressArray()`.
* `<x-milepost::progress>` Blade component that updates itself by polling the signed URL or through Laravel Echo.
* Broadcasting of state changes and throttled progress as `milepost.run.updated` (the `RunUpdated` event).
* Notifications for completed, failed, cancelled and stalled runs, to the owner and to on demand routes.
* New config sections: `api`, `notifications` and `broadcasting`. All are off by default.
* New dependencies: `illuminate/broadcasting`, `illuminate/http`, `illuminate/notifications`, `illuminate/routing` and `illuminate/view`.

Phase 3:

* Children report to their parent when they end. A parent counts finished children as items.
* `Run::rollup()` adds up the work of a whole tree of runs.
* `itemsPerSecond()`, `estimatedSecondsRemaining()` and `estimatedFinishAt()`.
* `Milepost::trackBatch()` and `Milepost::runForBatch()`. Jobs in a tracked batch become child runs.
* `TracksCommandRun` trait for Artisan commands.
* `->trackRun()` for scheduled tasks.
* New dependency: `illuminate/bus`.

Phase 2:

* `Run::markStalled()`, the `stale()` scope and the `RunStalled` event.
* A stalled run moves back to running when the work records progress, saves a checkpoint or sends a heartbeat.
* `milepost:reconcile` flags quiet runs as stalled and fails runs whose queued job is in the failed jobs table.
* `stale_after` config option.
* Opt in buffered counter writes with `buffered()`, `unbuffered()` and `flush()`.

Phase 0 and Phase 1:

* Package scaffold with Pest, Testbench, Pint and Larastan.
* `Run` and `RunItem` models and migration.
* Lifecycle: begin, complete, fail, cancel, pause, resume, restart.
* Atomic counters and a keyed ledger so retries cannot double count.
* Cooperative cancel and pause, and checkpoints.
* Queued job tracking through the `TrackRun` middleware and `InteractsWithRun` trait.
* `Milepost::track()` for work that is not a queued job.
* `HasRuns` trait, query scopes, events and the `milepost:prune` command.
