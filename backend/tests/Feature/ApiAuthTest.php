<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_database_connected(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database.connected', true);
    }

    public function test_user_can_register_fetch_profile_and_logout(): void
    {
        $registerResponse = $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $registerResponse->assertCreated()
            ->assertJsonStructure(['message', 'user' => ['id', 'name', 'email'], 'token', 'token_type']);

        $token = $registerResponse->json('token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'test@example.com');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Login User',
            'email' => 'login@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertCreated();

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'login@example.com',
            'password' => 'secret1234',
        ]);

        $loginResponse->assertOk()
            ->assertJsonStructure(['token', 'user'])
            ->assertJsonPath('user.email', 'login@example.com');
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'unknown@example.com',
            'password' => 'wrongpass',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }
}

