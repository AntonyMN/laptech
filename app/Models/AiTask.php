<?php

namespace App\Models;

use App\Events\AiTaskCompleted;
use App\Events\AiTaskProgressUpdated;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiTask extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'type',
        'status',
        'progress',
        'status_message',
        'payload',
        'result',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'result' => 'array',
            'progress' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Update progress and broadcast the event.
     */
    public function setProgress(int $progress, ?string $message = null): void
    {
        $this->update([
            'status' => 'processing',
            'progress' => min(100, max(0, $progress)),
            'status_message' => $message ?? $this->status_message,
        ]);

        if (class_exists(AiTaskProgressUpdated::class)) {
            broadcast(new AiTaskProgressUpdated($this));
        }
    }

    /**
     * Mark task as completed with results and broadcast event.
     */
    public function markCompleted(array $result, ?string $message = 'Completed'): void
    {
        $this->update([
            'status' => 'completed',
            'progress' => 100,
            'status_message' => $message,
            'result' => $result,
        ]);

        if (class_exists(AiTaskCompleted::class)) {
            broadcast(new AiTaskCompleted($this));
        }
    }

    /**
     * Mark task as failed with error and broadcast event.
     */
    public function markFailed(string $error): void
    {
        $this->update([
            'status' => 'failed',
            'status_message' => 'Failed: ' . $error,
            'error' => $error,
        ]);

        if (class_exists(AiTaskCompleted::class)) {
            broadcast(new AiTaskCompleted($this));
        }
    }
}

