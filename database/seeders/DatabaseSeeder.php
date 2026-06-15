<?php

namespace Database\Seeders;

use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->create([
            'name' => 'Alice Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $moderator = User::query()->create([
            'name' => 'Marta Moderator',
            'email' => 'moderator@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_MODERATOR,
        ]);

        $user = User::query()->create([
            'name' => 'Tom Writer',
            'email' => 'test@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_USER,
        ]);

        $tags = collect(['Insurance', 'Claims', 'Safety', 'Vehicle', 'Property'])
            ->map(fn (string $name) => Tag::query()->create([
                'name' => $name,
                'slug' => str($name)->slug(),
            ]));

        $posts = [
            [
                'user_id' => $user->id,
                'title' => 'Garage fire claim',
                'content' => 'A fire caused visible damage to the garage door and nearby wall.',
                'risk_score' => 70,
                'risk_level' => 'high',
                'tags' => ['Claims', 'Property'],
            ],
            [
                'user_id' => $moderator->id,
                'title' => 'Vehicle inspection notes',
                'content' => 'The vehicle inspection was completed without signs of theft or accident.',
                'risk_score' => 70,
                'risk_level' => 'high',
                'tags' => ['Vehicle', 'Safety'],
            ],
            [
                'user_id' => $admin->id,
                'title' => 'Policy update draft',
                'content' => 'A longer post describing general policy wording updates for customers and internal reviewers.',
                'risk_score' => 20,
                'risk_level' => 'low',
                'tags' => ['Insurance'],
            ],
        ];

        foreach ($posts as $postData) {
            $postTags = collect($postData['tags'])
                ->map(fn (string $name) => $tags->firstWhere('name', $name)->id);

            unset($postData['tags']);

            $post = Post::query()->create($postData);
            $post->tags()->sync($postTags);

            $post->comments()->createMany([
                [
                    'user_id' => $admin->id,
                    'body' => 'I checked the initial description and left this as a sample admin comment.',
                ],
                [
                    'user_id' => $moderator->id,
                    'body' => 'This is useful as a seeded moderation review example.',
                    'flagged' => $post->risk_level === 'high',
                    'flagged_by' => $post->risk_level === 'high' ? $moderator->id : null,
                    'flagged_at' => $post->risk_level === 'high' ? now() : null,
                ],
            ]);
        }
    }
}
