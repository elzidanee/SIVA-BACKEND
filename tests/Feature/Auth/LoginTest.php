<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_credentials_return_a_token_and_the_user(): void
    {
        $user = User::factory()->role(UserRole::Supervisor)->create([
            'name' => 'Supervisor Uji',
            'email' => 'supervisor@siva.test',
            'password' => 'rahasia-uji',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'supervisor@siva.test',
            'password' => 'rahasia-uji',
        ]);

        $response->assertOk()
            ->assertJsonPath('user', [
                'id' => $user->id,
                'name' => 'Supervisor Uji',
                'email' => 'supervisor@siva.test',
                'role' => 'supervisor',
            ]);
        $this->assertIsString($response->json('token'));
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_wrong_password_is_rejected_with_validation_error(): void
    {
        User::factory()->create(['email' => 'verifier@siva.test', 'password' => 'benar']);

        $this->postJson('/api/v1/auth/login', ['email' => 'verifier@siva.test', 'password' => 'salah'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('errors.email.0', 'Email atau kata sandi salah.');
    }

    public function test_missing_fields_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/login', [])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_throttled_after_ten_attempts_per_minute(): void
    {
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@siva.test', 'password' => 'salah'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@siva.test', 'password' => 'salah'])
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'RATE_LIMITED');
    }

    public function test_token_expires_after_eight_hours(): void
    {
        User::factory()->create(['email' => 'verifier@siva.test', 'password' => 'benar']);

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'verifier@siva.test', 'password' => 'benar'])
            ->json('token');

        $this->travel(479)->minutes();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->travel(2)->minutes();
        $this->withToken($token)->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }
}
