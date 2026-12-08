<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Database connection
    |--------------------------------------------------------------------------
    |
    | The connection used for Milepost tables. Leave null to use the default
    | connection of your application.
    |
    */

    'connection' => env('MILEPOST_DB_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | Table names
    |--------------------------------------------------------------------------
    */

    'tables' => [
        'runs' => 'milepost_runs',
        'items' => 'milepost_run_items',
    ],

    /*
    |--------------------------------------------------------------------------
    | Owner key type
    |--------------------------------------------------------------------------
    |
    | The type of the primary key of the models that own runs. Used by the
    | migration when it creates the owner morph columns. One of: int, uuid, ulid.
    | Set this before you publish and run the migration.
    |
    */

    'owner_key_type' => 'int',

    /*
    |--------------------------------------------------------------------------
    | Stop check interval
    |--------------------------------------------------------------------------
    |
    | Seconds between database checks when your code calls shouldStop() or
    | throwIfCancelled() inside a loop. Use 0 to check on every call.
    |
    */

    'stop_check_interval' => 1.0,

    /*
    |--------------------------------------------------------------------------
    | Stale after
    |--------------------------------------------------------------------------
    |
    | Seconds without a heartbeat before milepost:reconcile flags a running run
    | as stalled. A heartbeat is sent every time the work records progress, saves
    | a checkpoint or calls heartbeat(), so set this above the longest time your
    | work can go without doing any of those. A stalled run that reports again
    | moves back to running on its own.
    |
    */

    'stale_after' => 600,

    /*
    |--------------------------------------------------------------------------
    | Pruning
    |--------------------------------------------------------------------------
    |
    | Finished runs older than this many days are removed by milepost:prune.
    |
    */

    'prune_after_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | JSON API
    |--------------------------------------------------------------------------
    |
    | Off by default. When enabled, Milepost serves three routes:
    |
    |   GET  {prefix}/runs/{run}         progress, for users allowed to view it
    |   POST {prefix}/runs/{run}/cancel  ask a run to stop, for users allowed to cancel it
    |   GET  {prefix}/signed/runs/{run}  progress behind a signed URL, no login needed
    |
    | Who may view or cancel a run is decided by Milepost::authorizeUsing(). Out
    | of the box only the owner of a run is allowed. Add your own authentication
    | middleware (for example auth:sanctum) to the middleware list.
    |
    | Error messages are hidden from the JSON unless expose_errors is true,
    | because they can contain internal details.
    |
    */

    'api' => [
        'enabled' => false,
        'prefix' => 'milepost',
        'middleware' => ['api'],
        'signed_ttl' => 3600,
        'expose_errors' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | Off by default. 'on' lists the events that send a notification: completed,
    | failed, cancelled and stalled. The owner of the run is notified when it
    | uses the Notifiable trait. 'routes' lists extra on demand recipients, for
    | example ['mail' => 'ops@example.com']. Runs that belong to a parent are
    | skipped unless 'children' is true. 'include_error' puts the error message
    | of a failed run into the notification. 'notification' may name your own
    | notification class, which receives the run, the event name and the channels.
    |
    */

    'notifications' => [
        'enabled' => false,
        'on' => ['failed', 'stalled'],
        'channels' => ['mail'],
        'notify_owner' => true,
        'routes' => [],
        'children' => false,
        'include_error' => false,
        'notification' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Broadcasting
    |--------------------------------------------------------------------------
    |
    | Off by default. When enabled, every state change and (at most once per
    | progress_interval seconds) every progress update is broadcast as
    | milepost.run.updated on the private channel {channel}.{run id}. Register
    | the channel authorization in routes/channels.php, see docs/interfaces.md. Use
    | 'queue' to send the broadcasts on a queue of your choice.
    |
    */

    'broadcasting' => [
        'enabled' => false,
        'channel' => 'milepost.runs',
        'progress_interval' => 1.0,
        'queue' => null,
    ],

];
