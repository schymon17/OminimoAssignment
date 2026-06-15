<?php

namespace Tests\Feature;

use App\Jobs\CalculatePostRisk;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PostApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_post_with_tags_and_risk_job_is_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/posts', [
            'title' => 'Kitchen fire claim notes',
            'content' => 'There was a small fire in the kitchen and the cabinet took visible damage.',
            'tags' => ['Claims', 'Property', 'claims'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('title', 'Kitchen fire claim notes')
            ->assertJsonCount(2, 'tags');

        $post = Post::query()->firstOrFail();

        $this->assertSame($user->id, $post->user_id);
        $this->assertDatabaseHas('tags', ['slug' => 'claims']);
        $this->assertDatabaseHas('tags', ['slug' => 'property']);

        Queue::assertPushed(CalculatePostRisk::class, fn (CalculatePostRisk $job) => $job->postId === $post->id);
    }

    public function test_owner_can_update_and_delete_their_post(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $user->id]);

        Sanctum::actingAs($user);

        $this->putJson("/api/posts/{$post->id}", [
            'title' => 'Updated claim notes',
        ])->assertOk()
            ->assertJsonPath('title', 'Updated claim notes');

        $this->deleteJson("/api/posts/{$post->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
    }

    public function test_user_cannot_update_or_delete_someone_elses_post(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $owner->id]);

        Sanctum::actingAs($visitor);

        $this->putJson("/api/posts/{$post->id}", [
            'title' => 'Nope',
        ])->assertForbidden();

        $this->deleteJson("/api/posts/{$post->id}")
            ->assertForbidden();
    }

    public function test_admin_can_update_someone_elses_post(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $post = Post::factory()->create(['user_id' => $owner->id]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/posts/{$post->id}", [
            'title' => 'Admin update',
        ])->assertOk()
            ->assertJsonPath('title', 'Admin update');
    }

    public function test_owner_can_sync_tags(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $user->id]);
        Tag::factory()->create(['name' => 'Old', 'slug' => 'old']);

        Sanctum::actingAs($user);

        $this->putJson("/api/posts/{$post->id}/tags", [
            'tags' => ['Claims', 'Safety'],
        ])->assertOk()
            ->assertJsonCount(2, 'tags');

        $this->assertSame(['claims', 'safety'], $post->fresh()->tags()->orderBy('slug')->pluck('slug')->all());
    }

    public function test_post_show_eager_loads_author_tags_comments_and_counts(): void
    {
        $user = User::factory()->create();
        $post = Post::factory()->create(['user_id' => $user->id]);
        $tag = Tag::factory()->create(['name' => 'Claims', 'slug' => 'claims']);
        $post->tags()->attach($tag);
        $post->comments()->create([
            'user_id' => $user->id,
            'body' => 'Looks consistent.',
        ]);

        Sanctum::actingAs($user);

        $this->getJson("/api/posts/{$post->id}")
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('comments_count', 1)
            ->assertJsonCount(1, 'tags')
            ->assertJsonCount(1, 'comments');
    }
}
