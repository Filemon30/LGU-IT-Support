<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NewTicketSubmitted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, QueuesBroadcasts, SerializesModels;

    public function __construct(
        public string $ticketRefNum,
        public string $requesterName,
        public string $requesterType,
        public string $categoryName,
        public string $priorityName,
        public string $ticketStatus,
        public string $createdAt,
        public ?int $submittedBy = null,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tickets'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'new-ticket';
    }

    public function broadcastWith(): array
    {
        return [
            'ticket_ref_num' => $this->ticketRefNum,
            'requester_name' => $this->requesterName,
            'requester_type' => $this->requesterType,
            'category_name' => $this->categoryName,
            'priority_name' => $this->priorityName,
            'ticket_status' => $this->ticketStatus,
            'created_at' => $this->createdAt,
            'submitted_by' => $this->submittedBy,
        ];
    }
}
