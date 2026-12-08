<?php

namespace Milepost\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Milepost\Models\Run;
use Milepost\Support\RunPresenter;

/**
 * Sent when a run completes, fails, is cancelled or stalls. It is sent right
 * away and not queued, so it carries the run itself. Name your own class in
 * milepost.notifications.notification to change how it looks or to queue it.
 */
class RunNotification extends Notification
{
    /**
     * @param  string  $kind  completed, failed, cancelled or stalled.
     * @param  array<int, string>|null  $channels  Null uses milepost.notifications.channels.
     */
    public function __construct(
        public Run $run,
        public string $kind,
        public ?array $channels = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        if ($this->channels !== null) {
            return $this->channels;
        }

        /** @var array<int, string> $channels */
        $channels = (array) config('milepost.notifications.channels', ['mail']);

        return $channels;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $run = $this->run;

        $mail = (new MailMessage)
            ->subject($this->subject())
            ->line("The run \"{$run->name}\" {$this->verb()}.")
            ->line($this->counts());

        if ($run->durationInSeconds() !== null) {
            $mail->line('Duration: '.$run->durationInSeconds().' seconds.');
        }

        if ($this->errorText() !== null) {
            $mail->line('Error: '.$this->errorText());
        }

        return $mail;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        return [
            ...RunPresenter::present($this->run),
            'kind' => $this->kind,
            'error' => $this->errorText(),
        ];
    }

    protected function subject(): string
    {
        return 'Run '.$this->kind.': '.$this->run->name;
    }

    protected function verb(): string
    {
        return match ($this->kind) {
            'completed' => 'completed',
            'failed' => 'failed',
            'cancelled' => 'was cancelled',
            'stalled' => 'has stopped reporting progress and may be stuck',
            default => $this->kind,
        };
    }

    protected function counts(): string
    {
        $run = $this->run;

        $text = $run->processed_count.' processed, '.$run->failed_count.' failed, '.$run->skipped_count.' skipped';

        return $run->total === null ? $text.'.' : $text.' of '.$run->total.'.';
    }

    protected function errorText(): ?string
    {
        if (! config('milepost.notifications.include_error') || $this->run->last_error === null) {
            return null;
        }

        return Str::limit($this->run->last_error, 500);
    }
}
