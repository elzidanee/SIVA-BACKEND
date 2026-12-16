<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

final class DemoUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_one_demo_account_per_role_with_the_demo_password(): void
    {
        $this->seed(DemoUserSeeder::class);
        $this->seed(DemoUserSeeder::class);

        $users = User::query()->orderBy('id')->get();

        $this->assertSame(
            ['verifier@siva.test', 'supervisor@siva.test', 'admin@siva.test'],
            $users->pluck('email')->all(),
        );
        $this->assertSame(
            [UserRole::Verifier, UserRole::Supervisor, UserRole::Admin],
            $users->pluck('role')->all(),
        );
        $this->assertTrue(Hash::check('demo-password-test', $users->first()->password));
    }

    public function test_it_refuses_to_run_without_a_demo_password(): void
    {
        config(['siva.demo.password' => null]);

        $this->expectException(RuntimeException::class);

        $this->seed(DemoUserSeeder::class);
    }
}
