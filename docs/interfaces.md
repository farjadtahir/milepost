# JSON API, progress bar and alerts

## JSON API

Off by default. Turn it on in `config/milepost.php`:

```php
'api' => [
    'enabled' => true,
    'prefix' => 'milepost',
    'middleware' => ['api', 'auth:sanctum'],
    'signed_ttl' => 3600,
    'expose_errors' => false,
],
```

Three routes are served:

| Route | Name | Who |
| --- | --- | --- |
| `GET milepost/runs/{run}` | `milepost.runs.show` | users allowed to view the run |
| `POST milepost/runs/{run}/cancel` | `milepost.runs.cancel` | users allowed to cancel the run |
| `GET milepost/signed/runs/{run}` | `milepost.runs.signed` | anyone holding the signed URL |

The response is `{"data": {...}}` with the id, name, type, status, whether it has finished, the percentage, the counts, the speed, the seconds remaining, the dates and the duration. A run with children also gets a `rollup` object. Error messages are left out (`error` is null) unless you set `expose_errors` to true, because they can hold internal details.

Cancel answers 202. It asks the run to stop, and the work stops at its next check.

### Who may see a run

Out of the box only the owner of a run may view or cancel it, and a run without an owner is refused for everyone. Change that in a service provider:

```php
use Milepost\Facades\Milepost;
use Milepost\Models\Run;

Milepost::authorizeUsing(function (?User $user, Run $run, string $ability): bool {
    // $ability is "view" or "cancel"
    return $user?->isAdmin() || $run->owner?->is($user);
});
```

The same rule is available as `Milepost::authorizes($user, $run, 'view')`, so you can use it for your own routes and channels.

### Signed URLs

```php
$url = $run->progressUrl();          // valid for signed_ttl seconds
$url = $run->progressUrl(600);       // valid for ten minutes
$url = $run->progressUrl(now()->addDay());
```

Anyone with the link can read the progress of that run until it expires, with no login. Hand it only to people who may see the run. It returns null while the API is off. You can also build the array yourself with `$run->toProgressArray()`.

## Progress bar

```blade
<x-milepost::progress :run="$run" />
```

The component shows the name, a bar, the percentage and a status line ("Running: 5 of 10, about 12s left"). While the run is going it keeps itself up to date by fetching the signed URL, so the JSON API must be enabled. It stops by itself when the run finishes or when the link expires. It needs no Livewire, Alpine or build step.

| Attribute | Default | |
| --- | --- | --- |
| `:run` | required | A run or a run id |
| `:interval` | `2000` | Milliseconds between updates, at least 500 |
| `:poll` | `true` | Set to `false` for a snapshot that never updates |
| `:echo` | `false` | Listen through Laravel Echo instead of fetching |
| `:meta` | `true` | Show the status line |

Extra attributes such as `class` and `id` go to the outer element. The script and styles are added once per page. If you use a strict Content Security Policy, publish the view with `php artisan vendor:publish --tag=milepost-views` and move them into your own files. The bar uses the classes `milepost-progress`, `milepost-progress__bar` and so on, so it is easy to restyle.

Inside Livewire or Turbo, a component that appears after the page loaded is picked up on the next navigation event. You can also call `window.milepostScan()` yourself.

## Broadcasting

Off by default. Turn it on and every state change, and at most one progress update per second, is broadcast as `milepost.run.updated` on the private channel `milepost.runs.{id}`:

```php
'broadcasting' => [
    'enabled' => true,
    'channel' => 'milepost.runs',
    'progress_interval' => 1.0,
    'queue' => null,
],
```

Authorize the channel in `routes/channels.php`:

```php
use Milepost\Facades\Milepost;

Broadcast::channel('milepost.runs.{id}', fn ($user, string $id) => Milepost::authorizes($user, $id));
```

Then listen with Echo, or let the Blade component do it with `:echo="true"`:

```js
Echo.private(`milepost.runs.${id}`).listen('.milepost.run.updated', (run) => {
    console.log(run.percentage);
});
```

The payload is the same array as the JSON API. Broadcasts are queued like any other Laravel broadcast, and a broadcasting problem never breaks the work being tracked.

## Notifications

Off by default.

```php
'notifications' => [
    'enabled' => true,
    'on' => ['failed', 'stalled'],     // completed, failed, cancelled, stalled
    'channels' => ['mail'],
    'notify_owner' => true,
    'routes' => ['mail' => 'ops@example.com'],
    'children' => false,
    'include_error' => false,
],
```

The owner of the run is notified when the model uses the `Notifiable` trait. Addresses under `routes` are notified as well, without needing a model. Runs that belong to a parent are skipped unless `children` is true, so a batch of a thousand jobs does not send a thousand mails. The error message is left out of the notification unless `include_error` is true.

To change how the notification looks, or to queue it, extend `Milepost\Notifications\RunNotification` and name your class under `notification`. It receives the run, the event name and the channels.

[Back to the documentation index](README.md)
