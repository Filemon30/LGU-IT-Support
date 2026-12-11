<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TicketSoftDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, QueuesBroadcasts, SerializesModels;

    public function __construct(
        public int $ticketId,
        public string $ticketRefNum,
        public string $oldStatus,
        public string $categoryName
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tickets'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ticket-soft-deleted';
    }

    public function broadcastWith(): array
    {
        return [
            'ticket_id' => $this->ticketId,
            'ticket_ref_num' => $this->ticketRefNum,
            'old_status' => $this->oldStatus,
            'category_name' => $this->categoryName,
        ];
    }
}
