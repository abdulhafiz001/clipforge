<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VideoProgressEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $videoId,
        public array $data,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('video.'.$this->videoId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'VideoProgress';
    }

    public function broadcastWith(): array
    {
        return $this->data;
    }
}
