<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ClipReadyEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $clipId,
        public array $data,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('clip.'.$this->clipId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ClipReady';
    }

    public function broadcastWith(): array
    {
        return $this->data;
    }
}
