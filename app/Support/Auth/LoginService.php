<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Approval\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Exchanges credentials for a Sanctum personal access token that expires (PRD 12).
 */
final class LoginService
{
    public function __construct(private readonly AuditLog $auditLog) {}

    /**
     * @return array{token: string, user: User}
     *
     * @throws ValidationException
     */
    public function login(string $email, string $password): array
    {
        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi salah.'],
            ]);
        }

        $token = $user->createToken(
            'siva-api',
            ['*'],
            now()->addMinutes((int) config('siva.auth.token_ttl_minutes')),
        );

        $this->auditLog->append('auth.login', 'user', $user->id, 'user', $user->id, [
            'role' => $user->role->value,
        ]);

        return ['token' => $token->plainTextToken, 'user' => $user];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
