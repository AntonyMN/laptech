<?php

namespace App\Events;

use App\Models\BlogPost;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BlogDraftReadyForReview implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public BlogPost $post,
        public int $countdownMinutes = 60,
        public array $observances = []
    ) {
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('admin-alerts'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'blog.draft_ready';
    }

    public function broadcastWith(): array
    {
        return [
            'post_id' => $this->post->id,
            'title' => $this->post->title,
            'slug' => $this->post->slug,
            'excerpt' => $this->post->excerpt,
            'auto_publish_at' => $this->post->auto_publish_at?->toIso8601String(),
            'countdown_minutes' => $this->countdownMinutes,
            'observances' => $this->observances,
        ];
    }
}
