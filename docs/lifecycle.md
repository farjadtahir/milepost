# Lifecycle and events

## Lifecycle

Statuses: `pending`, `running`, `paused`, `stalled`, `completed`, `failed`, `cancelled`.

```php
$run->begin();          // pending or stalled to running
$run->complete();
$run->fail($exception);
$run->cancel();         // immediate
$run->requestCancel();  // asks the running work to stop
$run->pause();
$run->resume();
$run->restart();        // clears counters, ledger and checkpoint
$run->restartIfFailed();
```

Every change is a conditional update, so a run that has already finished cannot be changed by a late call. `restart()` does not undo side effects your work already caused.

### Cooperative cancel and pause

```php
foreach ($rows as $row) {
    if ($run->shouldStop()) {
        return;           // cancelled or paused
    }

    // or throw when cancelled, and let the middleware or track() record it
    $run->throwIfCancelled();
}
```

`shouldStop()` reads the database at most once per `milepost.stop_check_interval` seconds, so it is cheap to call inside a loop.

## Events

`RunStarted`, `RunCompleted`, `RunFailed`, `RunCancelled` and `RunStalled`, each with a public `$run` property.

[Back to the documentation index](README.md)
