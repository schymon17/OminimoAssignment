<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_update_and_delete_own_comment(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create();

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/comments', [
            'post_id' => $post->id,
            'body' => 'I checked the attached photos.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('body', 'I checked the attached photos.');

        $comment = Comment::query()->firstOrFail();

        $this->putJson("/api/comments/{$comment->id}", [
            'body' => 'Updated comment body.',
        ])->assertOk()
            ->assertJsonPath('body', 'Updated comment body.');

        $this->deleteJson("/api/comments/{$comment->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
    }

    public function test_user_cannot_update_someone_elses_comment(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $comment = Comment::factory()->create(['user_id' => $owner->id]);

        Sanctum::actingAs($visitor);

        $this->putJson("/api/comments/{$comment->id}", [
            'body' => 'Not allowed.',
        ])->assertForbidden();
    }

    public function test_moderator_can_delete_flag_and_unflag_comment(): void
    {
        $moderator = User::factory()->create(['role' => User::ROLE_MODERATOR]);
        $comment = Comment::factory()->create();

        Sanctum::actingAs($moderator);

        $this->postJson("/api/comments/{$comment->id}/flag")
            ->assertOk()
            ->assertJsonPath('flagged', true)
            ->assertJsonPath('flagged_by.id', $moderator->id);

        $this->deleteJson("/api/comments/{$comment->id}/flag")
            ->assertOk()
            ->assertJsonPath('flagged', false);

        $this->deleteJson("/api/comments/{$comment->id}")
            ->assertNoContent();
    }

    public function test_regular_user_cannot_moderate_comment(): void
    {
        $user = User::factory()->create();
        $comment = Comment::factory()->create();

        Sanctum::actingAs($user);

        $this->postJson("/api/comments/{$comment->id}/flag")
            ->assertForbidden();
    }

    public function test_comment_index_can_filter_by_post(): void
    {
        $user = User::factory()->create();
        $firstPost = Post::factory()->create();
        $secondPost = Post::factory()->create();
        Comment::factory()->create(['post_id' => $firstPost->id, 'body' => 'Included']);
        Comment::factory()->create(['post_id' => $secondPost->id, 'body' => 'Excluded']);

        Sanctum::actingAs($user);

        $this->getJson("/api/comments?post_id={$firstPost->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Included');
    }
}
