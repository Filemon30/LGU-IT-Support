<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, QueuesBroadcasts, SerializesModels;

    public function __construct(public int $ticketId, public string $status) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('tickets')];
    }

    public function broadcastAs(): string
    {
        return 'ticket-status-updated';
    }

    public function broadcastWith(): array
    {
        return ['ticket_id' => $this->ticketId, 'status' => $this->status];
    }
}
