<?php

namespace Tests\Feature;

use App\Jobs\CalculatePostRisk;
use App\Jobs\NotifyHighRiskPost;
use App\Models\Post;
use App\Services\RiskAssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BackgroundWorkTest extends TestCase
{
    use RefreshDatabase;

    public function test_calculate_post_risk_job_updates_score_and_dispatches_notification_for_high_risk_post(): void
    {
        Queue::fake([NotifyHighRiskPost::class]);

        $post = Post::factory()->create([
            'content' => 'Fire damage.',
            'risk_score' => 20,
            'risk_level' => 'low',
        ]);

        (new CalculatePostRisk($post->id))->handle(app(RiskAssessmentService::class));

        $post->refresh();

        $this->assertSame(80, $post->risk_score);
        $this->assertSame('high', $post->risk_level);

        Queue::assertPushed(NotifyHighRiskPost::class, fn (NotifyHighRiskPost $job) => $job->postId === $post->id);
    }

    public function test_archive_old_posts_command_archives_only_old_unarchived_posts(): void
    {
        $oldPost = Post::factory()->create([
            'created_at' => now()->subDays(400),
            'archived_at' => null,
        ]);
        $freshPost = Post::factory()->create([
            'created_at' => now()->subDays(20),
            'archived_at' => null,
        ]);
        $alreadyArchived = Post::factory()->create([
            'created_at' => now()->subDays(500),
            'archived_at' => now()->subDay(),
        ]);

        $this->artisan('posts:archive-old --days=365')
            ->expectsOutput('Archived 1 old posts.')
            ->assertSuccessful();

        $this->assertNotNull($oldPost->fresh()->archived_at);
        $this->assertNull($freshPost->fresh()->archived_at);
        $this->assertTrue($alreadyArchived->fresh()->archived_at->isSameDay(now()->subDay()));
    }
}
