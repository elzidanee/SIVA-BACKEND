<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demo accounts for each role (PRD Bagian 4). The password comes from DEMO_PASSWORD.
 */
final class DemoUserSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, role: UserRole}>
     */
    private const ACCOUNTS = [
        'verifier@siva.test' => ['name' => 'Verifikator Demo', 'role' => UserRole::Verifier],
        'supervisor@siva.test' => ['name' => 'Supervisor Demo', 'role' => UserRole::Supervisor],
        'admin@siva.test' => ['name' => 'Admin Demo', 'role' => UserRole::Admin],
    ];

    public function run(): void
    {
        $password = (string) config('siva.demo.password');

        if ($password === '') {
            throw new RuntimeException('DEMO_PASSWORD belum diisi di .env.');
        }

        foreach (self::ACCOUNTS as $email => $account) {
            User::query()->updateOrCreate(
                ['email' => $email],
                ['name' => $account['name'], 'role' => $account['role'], 'password' => $password],
            );
        }
    }
}
