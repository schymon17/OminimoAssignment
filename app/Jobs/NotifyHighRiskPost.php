<?php

namespace App\Jobs;

use App\Models\Post;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class NotifyHighRiskPost implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $postId)
    {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $post = Post::query()->with('user:id,name,email')->find($this->postId);

        if (! $post) {
            return;
        }

        Log::warning('High-risk post detected', [
            'post_id' => $post->id,
            'author' => $post->user?->email,
            'risk_score' => $post->risk_score,
            'risk_level' => $post->risk_level,
        ]);
    }
}
