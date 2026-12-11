<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketAssigned implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, QueuesBroadcasts, SerializesModels;

    public function __construct(
        public int $ticketId,
        public string $ticketRefNum,
        public string $assignedName,
        public string $ticketStatus
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tickets'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ticket-assigned';
    }

    public function broadcastWith(): array
    {
        return [
            'ticket_id' => $this->ticketId,
            'ticket_ref_num' => $this->ticketRefNum,
            'assigned_name' => $this->assignedName,
            'ticket_status' => $this->ticketStatus,
        ];
    }
}
