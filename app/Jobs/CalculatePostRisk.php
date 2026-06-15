<?php

namespace App\Jobs;

use App\Models\Post;
use App\Services\RiskAssessmentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CalculatePostRisk implements ShouldQueue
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
    public function handle(RiskAssessmentService $riskAssessment): void
    {
        $post = Post::query()->find($this->postId);

        if (! $post) {
            return;
        }

        $result = $riskAssessment->assess($post->content);

        $post->forceFill([
            'risk_score' => $result['score'],
            'risk_level' => $result['level'],
        ])->save();

        if ($result['level'] === 'high') {
            NotifyHighRiskPost::dispatch($post->id);
        }
    }
}
