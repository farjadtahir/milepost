<?php

namespace Milepost\Listeners;

use Illuminate\Notifications\AnonymousNotifiable;
use Milepost\Events\RunCancelled;
use Milepost\Events\RunCompleted;
use Milepost\Events\RunFailed;
use Milepost\Events\RunStalled;
use Milepost\Models\Run;
use Milepost\Notifications\RunNotification;
use Throwable;

/**
 * Sends the run notification when milepost.notifications.enabled is true.
 */
class SendRunNotification
{
    public function handle(RunCompleted|RunFailed|RunCancelled|RunStalled $event): void
    {
        if (! config('milepost.notifications.enabled')) {
            return;
        }

        $kind = match (true) {
            $event instanceof RunCompleted => 'completed',
            $event instanceof RunFailed => 'failed',
            $event instanceof RunCancelled => 'cancelled',
            default => 'stalled',
        };

        if (! in_array($kind, (array) config('milepost.notifications.on', ['failed', 'stalled']), true)) {
            return;
        }

        $run = $event->run;

        if ($run->parent_id !== null && ! config('milepost.notifications.children')) {
            return;
        }

        try {
            $this->notifyOwner($run, $kind);
            $this->notifyRoutes($run, $kind);
        } catch (Throwable $exception) {
            // A notification problem must never break the work that was tracked.
            report($exception);
        }
    }

    protected function notifyOwner(Run $run, string $kind): void
    {
        if (! config('milepost.notifications.notify_owner', true)) {
            return;
        }

        $owner = $run->owner;

        if ($owner !== null && method_exists($owner, 'notify')) {
            $owner->notify($this->make($run, $kind));
        }
    }

    protected function notifyRoutes(Run $run, string $kind): void
    {
        $routes = array_filter((array) config('milepost.notifications.routes', []));

        if ($routes === []) {
            return;
        }

        $notifiable = new AnonymousNotifiable;

        foreach ($routes as $channel => $route) {
            $notifiable->route((string) $channel, $route);
        }

        $notifiable->notify($this->make($run, $kind, array_map('strval', array_keys($routes))));
    }

    /**
     * @param  array<int, string>|null  $channels
     */
    protected function make(Run $run, string $kind, ?array $channels = null): RunNotification
    {
        /** @var class-string<RunNotification> $class */
        $class = config('milepost.notifications.notification') ?: RunNotification::class;

        return new $class($run, $kind, $channels);
    }
}
