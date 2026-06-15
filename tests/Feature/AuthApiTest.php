<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receives_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Sam Writer',
            'email' => 'sam@example.com',
            'password' => 'password',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'sam@example.com')
            ->assertJsonPath('user.role', User::ROLE_USER)
            ->assertJsonStructure(['token']);

        $this->assertDatabaseHas('users', [
            'email' => 'sam@example.com',
            'role' => User::ROLE_USER,
        ]);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        User::query()->create([
            'name' => 'Tom Writer',
            'email' => 'test@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_USER,
        ]);

        $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('user.email', 'test@example.com')
            ->assertJsonStructure(['token']);
    }

    public function test_login_rejects_bad_password(): void
    {
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password'),
        ]);

        $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_protected_api_routes_return_json_unauthorized_for_guests(): void
    {
        $this->getJson('/api/reports/posts/export')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }
}
