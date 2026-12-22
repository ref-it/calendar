<?php

namespace App\Events;

use App\Models\Monitor;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Teilt einem Monitor mit, dass er seine Daten neu laden soll.
 */
class MonitorUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public Monitor $monitor) {}

    public function broadcastOn(): Channel
    {
        return new Channel($this->monitor->channel());
    }

    public function broadcastAs(): string
    {
        return 'updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
