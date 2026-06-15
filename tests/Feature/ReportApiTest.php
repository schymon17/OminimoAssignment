<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_posts_report_filters_by_risk_level_comment_count_and_user_role(): void
    {
        $writer = User::factory()->create(['role' => User::ROLE_USER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $matching = Post::factory()->create([
            'user_id' => $writer->id,
            'title' => 'Matching high risk post',
            'risk_level' => 'high',
        ]);
        Comment::factory()->count(2)->create(['post_id' => $matching->id]);

        $wrongRole = Post::factory()->create([
            'user_id' => $admin->id,
            'title' => 'Admin high risk post',
            'risk_level' => 'high',
        ]);
        Comment::factory()->count(2)->create(['post_id' => $wrongRole->id]);

        Post::factory()->create([
            'user_id' => $writer->id,
            'title' => 'Low risk post',
            'risk_level' => 'low',
        ]);

        Sanctum::actingAs($writer);

        $this->getJson('/api/reports/posts?risk_level=high&min_comments=2&user_role=user&logic=and')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Matching high risk post');
    }

    public function test_posts_report_supports_or_filter_logic(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_USER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        Post::factory()->create([
            'user_id' => $user->id,
            'title' => 'High risk match',
            'risk_level' => 'high',
        ]);
        Post::factory()->create([
            'user_id' => $admin->id,
            'title' => 'Admin role match',
            'risk_level' => 'low',
        ]);
        Post::factory()->create([
            'user_id' => $user->id,
            'title' => 'No match',
            'risk_level' => 'low',
        ]);

        Sanctum::actingAs($user);

        $titles = collect($this->getJson('/api/reports/posts?risk_level=high&user_role=admin&logic=or')
            ->assertOk()
            ->json('data'))
            ->pluck('title')
            ->all();

        $this->assertContains('High risk match', $titles);
        $this->assertContains('Admin role match', $titles);
        $this->assertNotContains('No match', $titles);
    }

    public function test_comments_report_filters_by_flagged_status_and_post_risk(): void
    {
        $user = User::factory()->create();
        $highRiskPost = Post::factory()->create(['risk_level' => 'high']);
        $lowRiskPost = Post::factory()->create(['risk_level' => 'low']);

        Comment::factory()->create([
            'post_id' => $highRiskPost->id,
            'body' => 'Included flagged high risk comment',
            'flagged' => true,
        ]);
        Comment::factory()->create([
            'post_id' => $lowRiskPost->id,
            'body' => 'Excluded flagged low risk comment',
            'flagged' => true,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/reports/comments?flagged=1&risk_level=high&logic=and')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Included flagged high risk comment');
    }

    public function test_analytics_returns_totals_top_users_tags_and_risk_breakdown(): void
    {
        $user = User::factory()->create(['name' => 'Top Writer']);
        $tag = Tag::factory()->create(['name' => 'Claims', 'slug' => 'claims']);
        $post = Post::factory()->create([
            'user_id' => $user->id,
            'risk_level' => 'high',
        ]);
        $post->tags()->attach($tag);
        Comment::factory()->count(3)->create(['post_id' => $post->id, 'user_id' => $user->id]);

        Sanctum::actingAs($user);

        $this->getJson('/api/reports/analytics')
            ->assertOk()
            ->assertJsonPath('total_posts', 1)
            ->assertJsonPath('total_comments', 3)
            ->assertJsonPath('average_comments_per_post', 3)
            ->assertJsonPath('top_users.0.name', 'Top Writer')
            ->assertJsonPath('most_common_tags.0.slug', 'claims')
            ->assertJsonPath('risk_breakdown.high', 1);
    }

    public function test_posts_report_can_be_exported_as_csv(): void
    {
        $user = User::factory()->create();
        Post::factory()->create([
            'user_id' => $user->id,
            'title' => 'Exportable report row',
            'risk_level' => 'high',
            'risk_score' => 80,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/reports/posts/export?risk_level=high');

        $response->assertOk();
        $this->assertStringContainsString('posts-report.csv', $response->headers->get('content-disposition'));
        $this->assertStringContainsString('Exportable report row', $response->streamedContent());
    }

    public function test_comments_report_can_be_exported_as_csv(): void
    {
        $user = User::factory()->create();
        Comment::factory()->create([
            'user_id' => $user->id,
            'body' => 'Exportable comment row',
            'flagged' => true,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/reports/comments/export?flagged=1');

        $response->assertOk();
        $this->assertStringContainsString('comments-report.csv', $response->headers->get('content-disposition'));
        $this->assertStringContainsString('Exportable comment row', $response->streamedContent());
    }
}
