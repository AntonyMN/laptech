<?php

namespace App\Events;

use App\Models\AiTask;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AiTaskProgressUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AiTask $task)
    {
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('ai-tasks.' . $this->task->id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'progress.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->task->id,
            'type' => $this->task->type,
            'status' => $this->task->status,
            'progress' => $this->task->progress,
            'status_message' => $this->task->status_message,
        ];
    }
}

