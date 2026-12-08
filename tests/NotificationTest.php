<?php

use Illuminate\Support\Facades\Notification;
use Milepost\Models\Run;
use Milepost\Notifications\RunNotification;
use Milepost\Tests\Fixtures\CustomRunNotification;

beforeEach(function () {
    Notification::fake();
});

it('sends nothing while notifications are off', function () {
    Run::start('Export', owner: member())->fail('boom');

    Notification::assertNothingSent();
});

it('notifies the owner when a run fails', function () {
    config()->set('milepost.notifications.enabled', true);

    $owner = member();

    Run::start('Export', owner: $owner)->fail('boom');

    Notification::assertSentTo($owner, RunNotification::class, fn (RunNotification $notification, array $channels) => $notification->kind === 'failed' && $channels === ['mail']);
});

it('only notifies for the listed events', function () {
    config()->set('milepost.notifications.enabled', true);

    $owner = member();

    Run::start('Export', owner: $owner)->complete();

    Notification::assertNothingSent();

    config()->set('milepost.notifications.on', ['completed', 'cancelled']);

    Run::start('Export', owner: $owner)->complete();
    Run::start('Export', owner: $owner)->cancel();

    Notification::assertSentToTimes($owner, RunNotification::class, 2);
});

it('notifies when a run stalls', function () {
    config()->set('milepost.notifications.enabled', true);

    $owner = member();

    Run::start('Export', owner: $owner)->markStalled();

    Notification::assertSentTo($owner, RunNotification::class, fn (RunNotification $notification) => $notification->kind === 'stalled');
});

it('can skip the owner', function () {
    config()->set('milepost.notifications.enabled', true);
    config()->set('milepost.notifications.notify_owner', false);

    Run::start('Export', owner: member())->fail('boom');

    Notification::assertNothingSent();
});

it('sends to on demand routes', function () {
    config()->set('milepost.notifications.enabled', true);
    config()->set('milepost.notifications.routes', ['mail' => 'ops@example.com']);

    Run::start('Export')->fail('boom');

    Notification::assertSentOnDemand(
        RunNotification::class,
        fn (RunNotification $notification, array $channels, object $notifiable) => $channels === ['mail']
            && $notifiable->routes['mail'] === 'ops@example.com',
    );
});

it('skips runs that belong to a parent unless asked', function () {
    config()->set('milepost.notifications.enabled', true);

    $owner = member();
    $parent = Run::start('Parent', owner: $owner);

    Run::start('Child', parent: $parent, owner: $owner)->fail('boom');

    Notification::assertNothingSent();

    config()->set('milepost.notifications.children', true);

    Run::start('Child', parent: $parent, owner: $owner)->fail('boom');

    Notification::assertSentToTimes($owner, RunNotification::class, 1);
});

it('uses your own notification class', function () {
    config()->set('milepost.notifications.enabled', true);
    config()->set('milepost.notifications.notification', CustomRunNotification::class);

    $owner = member();

    Run::start('Export', owner: $owner)->fail('boom');

    Notification::assertSentTo($owner, CustomRunNotification::class);

    $run = Run::start('Export')->fail('boom');

    expect((new CustomRunNotification($run, 'failed'))->toMail($owner)->subject)->toBe('Custom: Run failed: Export');
});

it('builds the mail message', function () {
    $run = Run::start('Export', total: 10)->fail('boom');
    $run->refresh();

    $mail = (new RunNotification($run, 'failed'))->toMail(member());

    expect($mail->subject)->toBe('Run failed: Export')
        ->and($mail->introLines)->toContain('The run "Export" failed.')
        ->and($mail->introLines)->toContain('0 processed, 0 failed, 0 skipped of 10.')
        ->and(collect($mail->introLines)->contains(fn (string $line) => str_starts_with($line, 'Error:')))->toBeFalse();
});

it('includes the error message only when asked to', function () {
    $run = Run::start('Export')->fail('boom');

    config()->set('milepost.notifications.include_error', true);

    $mail = (new RunNotification($run, 'failed'))->toMail(member());

    expect($mail->introLines)->toContain('Error: boom')
        ->and((new RunNotification($run, 'failed'))->toArray(member())['error'])->toBe('boom');
});

it('describes the run for the database channel', function () {
    $run = Run::start('Export', total: 4);

    $array = (new RunNotification($run, 'completed', ['database']))->toArray(member());

    expect($array)->toMatchArray(['name' => 'Export', 'kind' => 'completed', 'total' => 4])
        ->and((new RunNotification($run, 'completed', ['database']))->via(member()))->toBe(['database']);
});
