# Testing code that uses Milepost

Milepost has no fake. Runs are ordinary Eloquent models in your test database, so you assert on them directly.

## Tracked jobs

The tracking is a job middleware, so `dispatchSync()` and the sync queue driver track a job exactly like a real worker does:

```php
use Milepost\Enums\RunStatus;
use Milepost\Models\Run;

it('syncs the contacts', function () {
    Contact::factory()->count(3)->create();

    SyncContacts::dispatchSync();

    $run = Run::query()->sole();

    expect($run->status)->toBe(RunStatus::Completed)
        ->and($run->processed_count)->toBe(3);
});
```

`Queue::fake()` stops the job from running, so no run is created. A run is created when the job starts, not when it is dispatched.

## Work that you start yourself

```php
$run = Milepost::start('Import', total: 2);

$run->advance();
$run->advance();
$run->complete();

expect($run->fresh()->percentage())->toBe(100.0);
```

## Cancel and pause

Ask the run to stop before the work starts, or from inside the work, and check that the work obeys:

```php
$run = Milepost::start('Import', total: 100);
$run->requestCancel();

expect($run->shouldStop())->toBeTrue();
```

Set `milepost.stop_check_interval` to `0` in your tests so every check reads the database.

## Events, broadcasts and notifications

```php
Event::fake([RunUpdated::class]);
config()->set('milepost.broadcasting.enabled', true);

Milepost::start('Import')->complete();

Event::assertDispatched(RunUpdated::class);
```

```php
Notification::fake();
config()->set('milepost.notifications.enabled', true);

Milepost::start('Export', owner: $user)->fail('boom');

Notification::assertSentTo($user, RunNotification::class);
```

## Who may see a run

Set your rule in the test with `Milepost::authorizeUsing()`. The API tests of this package are a good template: enable `milepost.api.enabled`, act as a user and call `getJson('/milepost/runs/'.$run->id)`.

## Package tests

To use the migration in a Testbench test case, load the stub the way this package does:

```php
(include __DIR__.'/../database/migrations/create_milepost_tables.php.stub')->up();
```

[Back to the documentation index](README.md)
