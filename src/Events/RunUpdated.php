<?php

namespace Milepost\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/**
 * Broadcast when a run changes state or makes progress. Only sent when
 * milepost.broadcasting.enabled is true. It carries a plain array, not the
 * model, so the queued broadcast always shows the state at the time it was sent.
 */
class RunUpdated implements ShouldBroadcast
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  string  $reason  Either "status" or "progress".
     */
    public function __construct(
        public string $runId,
        public array $payload,
        public string $reason = 'progress',
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $prefix = (string) config('milepost.broadcasting.channel', 'milepost.runs');

        return [new PrivateChannel($prefix.'.'.$this->runId)];
    }

    public function broadcastAs(): string
    {
        return 'milepost.run.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload + ['reason' => $this->reason];
    }

    public function broadcastQueue(): ?string
    {
        $queue = config('milepost.broadcasting.queue');

        return is_string($queue) ? $queue : null;
    }
}
