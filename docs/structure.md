# Structure: parents, batches, commands and schedules

## Parent and child runs

Pass a parent when you start a run:

```php
$parent = Run::start('Nightly import', total: 3, begin: false);

$contacts = Run::start('Contacts', total: 5000, parent: $parent);
$orders = Run::start('Orders', total: 1200, parent: $parent);
```

When a child ends it reports to its parent, which counts finished children as items: a completed child is processed, a failed child is failed, and a cancelled child is skipped. Each child is recorded once, keyed by its own id, so reporting twice changes nothing, and a child that fails and later completes after a restart moves from failed to processed.

The parent's own percentage therefore means "children finished". To see the progress of the actual work across the whole tree, use `rollup()`:

```php
$rollup = $parent->rollup();

$rollup->percentage;   // 0 to 100, or null while any run has an unknown total
$rollup->total;
$rollup->processed;
$rollup->failed;
$rollup->skipped;
$rollup->runs;         // runs in the tree, including the parent
$rollup->isFinished(); // every run in the tree has ended
```

A rollup adds up the runs that have no children, at any depth. A run that only groups other runs adds nothing of its own, which is why the item counts are never counted twice. A rollup reads the database, so counts waiting in a buffer are not included until they are flushed.

Ending the parent is up to you, for example with `Milepost::track()` around the work that starts the children. Batches end their parent run for you.

## Tracking batches

Wrap a pending batch with `trackBatch()`:

```php
use Illuminate\Support\Facades\Bus;
use Milepost\Facades\Milepost;

$batch = Milepost::trackBatch(
    Bus::batch([new ImportChunk(1), new ImportChunk(2), new ImportChunk(3)]),
    'Import contacts',
)->dispatch();

$run = Milepost::runForBatch($batch);   // or pass the batch id
```

The batch gets one parent run. Every job in the batch that implements `TracksRun` becomes a child run of it, and the parent counts finished jobs live. When the batch ends, the parent is cancelled if the batch was cancelled, failed if any job failed, and completed otherwise.

The parent total is the number of `TracksRun` jobs the batch holds when you call `trackBatch()`. Jobs added to the batch later still count, and the percentage stops at 100. Jobs in a batch that do not implement `TracksRun` are not tracked.

## Tracking Artisan commands

Use the trait on a command and record progress with `commandRun()`:

```php
use Illuminate\Console\Command;
use Milepost\Concerns\TracksCommandRun;

class SyncContacts extends Command
{
    use TracksCommandRun;

    protected $signature = 'contacts:sync';

    public function handle(): int
    {
        foreach (Contact::query()->cursor() as $contact) {
            $contact->syncToCrm();
            $this->commandRun()->advance();
        }

        return self::SUCCESS;
    }
}
```

Each execution is one run. It completes on exit code 0 and fails on any other exit code or an exception, which is rethrown. The optional methods `runName()`, `runTotal()`, `runOwner()` and `runMetadata()` describe the run. Arguments and options are not stored.

## Tracking scheduled tasks

```php
Schedule::command('reports:build')->daily()->trackRun();
Schedule::call(fn () => Cache::flush())->hourly()->trackRun('Flush cache');
```

A run is created when the task starts and ends with it. This works for tasks that run in the foreground. A task that uses `runInBackground()` finishes in another process, so its run is not ended.

[Back to the documentation index](README.md)
