# Known limits

* A run is created when its job starts running, not when the job is dispatched. A job that never reaches a worker has no run yet.
* A batch run is created when you call `trackBatch()`. If the batch is never dispatched, that run stays pending.
* The estimate of time remaining is a plain average, not a moving one.
* Stalled detection depends on the work reporting. A run that never calls `advance()`, `saveCheckpoint()` or `heartbeat()` looks quiet after `stale_after` seconds.
* The progress bar polls or listens, and does not use Livewire. A Livewire component and a Pulse card are planned as separate packages.
* Notifications are sent right away from the process that ended the run. Queue them with your own notification class if that matters.
* A signed URL cannot be revoked before it expires. Keep `signed_ttl` short for sensitive runs.

[Back to the documentation index](README.md)
