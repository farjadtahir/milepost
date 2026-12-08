# Getting started

## Requirements

* PHP 8.2 or higher
* Laravel 11, 12 or 13

## Installation

```bash
composer require farjadtahir/milepost
php artisan vendor:publish --tag=milepost-migrations
php artisan migrate
```

Optionally publish the config file:

```bash
php artisan vendor:publish --tag=milepost-config
```

If the models that own runs use UUID or ULID keys, set `owner_key_type` in the config before you run the migration.

## Tracking a queued job

Implement `TracksRun`, use the `InteractsWithRun` trait, and call `$this->run()` inside `handle()`.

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

The run starts when the job starts, completes when `handle()` returns, and fails when the queue gives up on the job. The optional methods `runName()`, `runTotal()`, `runOwner()` and `runMetadata()` describe the run.

The trait adds a `middleware()` method. If your job already has one, add `new \Milepost\Middleware\TrackRun` to it yourself.

## Tracking other work

```php
use Milepost\Facades\Milepost;
use Milepost\Models\Run;

$result = Milepost::track(function (Run $run) use ($rows) {
    foreach ($rows as $row) {
        $row->import();
        $run->advance();
    }

    return $rows->count();
}, name: 'Import contacts', total: $rows->count());
```

`track()` completes the run when the callback returns, fails it if the callback throws (the exception is rethrown), and cancels it if the callback throws `RunCancelledException`.

For full control start and finish the run yourself:

```php
$run = Run::start('Import contacts', total: 500, owner: $account);

$run->advance();
$run->missed($exception, key: 'row-42', metadata: ['line' => 42]);
$run->complete();
```

[Back to the documentation index](README.md)
