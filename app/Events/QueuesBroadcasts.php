<?php

namespace App\Events;

trait QueuesBroadcasts
{
    public int $tries = 3;

    public int $timeout = 15;

    public array $backoff = [1, 5];

    public bool $afterCommit = true;

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }

    public function shouldBroadcastNow(): bool
    {
        return ! config('broadcasting.queue_events');
    }
}
