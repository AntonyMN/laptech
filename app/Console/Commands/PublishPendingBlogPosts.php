<?php

namespace App\Console\Commands;

use App\Events\BlogPostAutoPublished;
use App\Models\BlogPost;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PublishPendingBlogPosts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'blog:publish-pending';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Publish AI-generated draft blog posts whose 60-minute HITL countdown has elapsed without cancellation';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $duePosts = BlogPost::pendingAutoPublish()
            ->where('auto_publish_at', '<=', now())
            ->get();

        if ($duePosts->isEmpty()) {
            return self::SUCCESS;
        }

        $count = 0;
        foreach ($duePosts as $post) {
            $post->update([
                'is_published' => true,
                'published_at' => now(),
                'auto_publish_at' => null,
                'auto_publish_cancelled' => false,
            ]);

            try {
                event(new BlogPostAutoPublished($post));
            } catch (\Throwable $e) {
                Log::warning('Failed broadcasting BlogPostAutoPublished: ' . $e->getMessage());
            }

            $count++;
            $this->info("Auto-published HITL blog post #{$post->id}: {$post->title}");
        }

        return self::SUCCESS;
    }
}
