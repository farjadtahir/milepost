<?php

namespace Milepost\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Milepost\Models\Run;
use Milepost\Support\RunPresenter;

/**
 * <x-milepost::progress :run="$run" />
 *
 * A progress bar for a run. It shows the state at render time and, while the
 * run is still going, keeps itself up to date: by polling the signed JSON URL
 * when the API is enabled, or by listening on the private channel through
 * Laravel Echo when $echo is true and broadcasting is enabled.
 */
class Progress extends Component
{
    protected Run $run;

    /**
     * @param  Run|string  $run  A run or a run id.
     * @param  int  $interval  Milliseconds between polls.
     * @param  bool  $poll  Set to false to show a snapshot that never updates.
     * @param  bool  $echo  Listen through Laravel Echo instead of polling.
     * @param  bool  $meta  Show the line with the status, counts and time left.
     */
    public function __construct(
        Run|string $run,
        protected int $interval = 2000,
        protected bool $poll = true,
        protected bool $echo = false,
        protected bool $meta = true,
    ) {
        $this->run = $run instanceof Run ? $run : Run::query()->findOrFail($run);
    }

    public function render(): View
    {
        $data = RunPresenter::present($this->run);

        $live = $this->poll && ! $data['finished'];

        $channel = $live && $this->echo && config('milepost.broadcasting.enabled')
            ? (string) config('milepost.broadcasting.channel', 'milepost.runs').'.'.$this->run->getKey()
            : null;

        /** @var view-string $view */
        $view = 'milepost::components.progress';

        return view($view, [
            'data' => $data,
            'url' => $live && $channel === null ? $this->run->progressUrl() : null,
            'channel' => $channel,
            'interval' => max(500, $this->interval),
            'meta' => $this->meta,
            'metaText' => static::describe($data),
        ]);
    }

    /**
     * The status line. The script in the view builds the same text on updates.
     * Not public, because Blade would hand every public method to the view.
     *
     * @param  array<string, mixed>  $data
     */
    protected static function describe(array $data): string
    {
        $handled = (int) $data['processed'] + (int) $data['failed'] + (int) $data['skipped'];

        $text = ucfirst((string) $data['status']).': ';
        $text .= $data['total'] === null ? $handled.' handled' : $handled.' of '.$data['total'];

        if ((int) $data['failed'] > 0) {
            $text .= ', '.$data['failed'].' failed';
        }

        if ((int) $data['skipped'] > 0) {
            $text .= ', '.$data['skipped'].' skipped';
        }

        if ($data['seconds_remaining'] !== null) {
            $seconds = (int) $data['seconds_remaining'];

            $text .= ', about '.($seconds >= 60 ? intdiv($seconds, 60).'m '.($seconds % 60).'s' : $seconds.'s').' left';
        }

        return $text;
    }
}
