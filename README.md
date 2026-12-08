<p align="center">
  <img src="https://raw.githubusercontent.com/farjadtahir/milepost/main/art/banner.svg" alt="Milepost: progress tracking for long running work in Laravel" width="100%">
</p>

<p align="center">
  <a href="https://github.com/farjadtahir/milepost/actions/workflows/tests.yml"><img src="https://github.com/farjadtahir/milepost/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4" alt="PHP 8.2 and up">
  <img src="https://img.shields.io/badge/Laravel-12%20%7C%2013-ff2d20" alt="Laravel 12 and 13">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-green" alt="MIT license"></a>
</p>

<p align="center">
  <a href="https://ko-fi.com/B5Y52BKCTP"><img src="https://ko-fi.com/img/githubbutton_sm.svg" alt="Support Milepost on Ko-fi"></a>
</p>

Track the progress of long running work in Laravel: imports, exports, syncs, backfills, cleanup jobs and queued workflows. Milepost records what ran, how far it got, what failed and which model it belongs to.

Status: feature complete for 1.0 and not yet released. Everything here is covered by tests, and the API is not expected to change before 1.0 unless testing finds a problem.

**Contents:** [Why Milepost](#why-milepost) · [Requirements](#requirements) · [Installation](#installation) · [A first run](#a-first-run) · [What it looks like](#what-it-looks-like) · [Examples](#examples) · [Cost](#how-much-does-it-cost) · [Documentation](#documentation) · [Support](#support) · [Contributing](#contributing) · [License](#license)

## Why Milepost

* **Retry safe counting.** Record an item with a key and recording it again is ignored. A queue retry cannot double count.
* **Atomic counters.** Progress is added in the database with one statement, so parallel workers never overwrite each other.
* **Final states are final.** A late write can never turn a cancelled, failed or completed run back into a running one.
* **Retries share one run.** A queued job that is retried keeps the same run, matched by its queue job uuid.
* **Works with `dispatchSync`.** Tracking is a job middleware, so synchronous dispatch is tracked the same way. For direct `handle()` calls use `Milepost::track()`.
* **Cooperative cancel and pause**, and checkpoints so work can continue from a saved cursor.
* **Self healing runs.** A run that goes quiet is flagged as stalled, and moves back to running by itself if the work reports again.
* **Buffered writes** for very large loops, so a million items do not mean a million queries.
* **Structure.** Parent and child runs with a rolled up percentage, job batches, Artisan commands and scheduled tasks, and an estimate of the time remaining.
* **Surface.** A JSON endpoint with signed URLs, a Blade progress bar, live updates through Laravel Echo, and notifications.

## Requirements

* PHP 8.2 or higher
* Laravel 12 or 13

## Installation

```bash
composer require farjadtahir/milepost
php artisan vendor:publish --tag=milepost-migrations
php artisan migrate
```

Optionally publish the config file with `php artisan vendor:publish --tag=milepost-config`. If the models that own runs use UUID or ULID keys, set `owner_key_type` in the config before you run the migration.

## A first run

Track a queued job. Implement `TracksRun`, use the `InteractsWithRun` trait and call `$this->run()` inside `handle()`:

```php
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Milepost\Concerns\InteractsWithRun;
use Milepost\Contracts\TracksRun;

class SyncContacts implements ShouldQueue, TracksRun
{
    use InteractsWithRun, Queueable;

    public function runName(): string
    {
        return 'Sync contacts';
    }

    public function runTotal(): ?int
    {
        return Contact::count();
    }

    public function handle(): void
    {
        foreach (Contact::query()->cursor() as $contact) {
            $this->run()->throwIfCancelled();

            $contact->syncToCrm();

            // Keyed, so a retry that reaches this contact again is not counted twice.
            $this->run()->advance((string) $contact->getKey());
        }
    }
}
```

The run starts when the job starts, completes when `handle()` returns, and fails when the queue gives up on the job. Track any other work with `Milepost::track()`:

```php
use Milepost\Facades\Milepost;
use Milepost\Models\Run;

Milepost::track(function (Run $run) use ($rows) {
    foreach ($rows as $row) {
        $row->import();
        $run->advance();
    }
}, name: 'Import contacts', total: $rows->count());
```

Show it to your users:

```blade
<x-milepost::progress :run="$run" />
```

## What it looks like

The progress bar is plain HTML and CSS, with no Livewire, Alpine or build step. It takes its font and text color from the page around it, and the classes are easy to restyle. From top to bottom: a running run with a time estimate, a run with failed and skipped items, a run whose total is not known yet, and a run that completed, stalled and failed.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/farjadtahir/milepost/main/art/screenshots/progress-dark.png">
    <img src="https://raw.githubusercontent.com/farjadtahir/milepost/main/art/screenshots/progress-light.png" alt="The Milepost progress bar in six states: running, running with failures, unknown total, completed, stalled and failed" width="520">
  </picture>
</p>

The screenshots were rendered in a browser from the component's own stylesheet and status line. The page background, cards and font are the host page's, not part of the package.

## Examples

### Resume an import after a crash

Save a cursor as you go. When the queue retries the job, it picks up where it stopped, and the run keeps one set of counts.

```php
public function handle(): void
{
    $after = $this->run()->checkpoint['last_id'] ?? 0;

    Order::query()
        ->where('id', '>', $after)
        ->chunkById(500, function ($orders) {
            foreach ($orders as $order) {
                $this->run()->throwIfCancelled();

                try {
                    $order->exportToAccounting();
                    $this->run()->advance((string) $order->getKey());
                } catch (Throwable $e) {
                    // Record the bad row and keep going.
                    $this->run()->missed($e->getMessage(), (string) $order->getKey());
                }
            }

            $this->run()->saveCheckpoint(['last_id' => $orders->last()->getKey()]);
        });
}
```

### Track a batch of jobs

One parent run for the whole batch, and one child run for every job that implements `TracksRun`.

```php
$batch = Milepost::trackBatch(
    Bus::batch([new ImportChunk(1), new ImportChunk(2), new ImportChunk(3)]),
    'Import contacts',
)->dispatch();

$rollup = Milepost::runForBatch($batch)->rollup();

$rollup->percentage;   // progress of the actual work across every child
$rollup->failed;
$rollup->isFinished();
```

### Track a command and a schedule

```php
// app/Console/Commands/SyncContacts.php
use TracksCommandRun;

// routes/console.php
Schedule::command('contacts:sync')->hourly()->trackRun();
Schedule::command('milepost:reconcile')->everyMinute();
Schedule::command('milepost:prune')->daily();
```

### Handle a very large loop

Hold the counts in memory and write them in batches, so a million items do not mean a million queries.

```php
$run = Run::start('Backfill', total: 1_000_000)->buffered(every: 500, seconds: 2);

foreach ($rows as $row) {
    $row->backfill();
    $run->advance();
}

$run->complete(); // writes anything still waiting
```

### Show progress to your users

Turn the API on in `config/milepost.php`, decide who may see a run, and drop in the component. Runs are visible to their owner only, until you say otherwise.

```php
// A service provider
Milepost::authorizeUsing(
    fn (?User $user, Run $run, string $ability) => $user?->isAdmin() || $run->owner?->is($user),
);
```

```blade
<x-milepost::progress :run="$run" />
```

```php
$run->percentage();                  // 42.5
$run->estimatedSecondsRemaining();   // 118
$run->progressUrl();                 // a signed link, valid for an hour by default
```

### Get told when something goes wrong

```php
// config/milepost.php
'notifications' => [
    'enabled' => true,
    'on' => ['failed', 'stalled'],
    'channels' => ['mail'],
    'routes' => ['mail' => 'ops@example.com'],
],
```

A run that goes quiet is flagged as stalled by `milepost:reconcile`, and it moves back to running by itself if the work reports again.

## How much does it cost?

The cost of recording progress depends on how you record it:

| Call | Database work |
| --- | --- |
| `advance()` | One update per call, and counters are added in the database so parallel workers never overwrite each other. |
| `advance()` on a buffered run | One update for every `every` calls, or every `seconds`, whichever comes first. |
| `advance($key)` | Written at once, together with the ledger entry that makes a retry safe. |
| `shouldStop()` | Reads the database at most once per `stop_check_interval`, so it is cheap inside a loop. |

The test suite has more than 140 tests, and CI runs them on SQLite, MySQL 8.4, MariaDB 11.4 and PostgreSQL 16, across PHP 8.2 to 8.4 and Laravel 12 and 13.

The package ships a benchmark that prints time and query counts for each of these calls, with the final counts asserted so a fast but wrong result fails. It does not ship numbers, because numbers from one machine say little about yours. Run it against your own database:

```bash
composer bench
MILEPOST_BENCH_ITEMS=50000 composer bench
```

See [Benchmarks](docs/benchmarks.md) for how to read the output and how to compare with another package fairly.

## Documentation

| Page | What it covers |
| --- | --- |
| [Getting started](docs/getting-started.md) | Requirements, installation, tracking jobs and other work |
| [Recording and reading progress](docs/progress.md) | `advance`, `skip`, `missed`, checkpoints, percentages, time remaining, scopes |
| [Lifecycle and events](docs/lifecycle.md) | Statuses, cancel, pause, restart, events |
| [Structure](docs/structure.md) | Parent and child runs, rollups, batches, Artisan commands, scheduled tasks |
| [Resilience](docs/resilience.md) | Stalled runs, buffered writes, pruning |
| [JSON API, progress bar and alerts](docs/interfaces.md) | Endpoints, signed URLs, the Blade component, broadcasting, notifications |
| [Testing](docs/testing.md) | How to test code that uses Milepost |
| [Migrating from DirectoryTree Progress](docs/migrating.md) | Name by name mapping and the differences in behavior |
| [Comparison with Progress](docs/comparison.md) | An honest side by side |
| [Benchmarks](docs/benchmarks.md) | How to measure throughput and queries yourself |
| [Known limits](docs/limits.md) | What this version does not do |

## Support

Milepost is free and open source. If it saves you time, you can support its development on Ko-fi:

[![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/B5Y52BKCTP)

## Contributing

```bash
composer install
composer check    # code style, static analysis and tests
composer bench    # optional throughput benchmarks
```

See [CONTRIBUTING.md](CONTRIBUTING.md). Report security problems as described in [SECURITY.md](SECURITY.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md) and upgrade notes in [UPGRADING.md](UPGRADING.md).

## License

MIT. See the [LICENSE](LICENSE) file.
