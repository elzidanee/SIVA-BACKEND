<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\Ability;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AbilityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{UserRole, Ability, bool}>
     */
    public static function matrix(): array
    {
        return [
            'verifier runs agent' => [UserRole::Verifier, Ability::RunAgent, true],
            'verifier approves proposal' => [UserRole::Verifier, Ability::ApproveProposal, true],
            'verifier cannot give second approval' => [UserRole::Verifier, Ability::GiveSecondApproval, false],
            'verifier cannot view audit' => [UserRole::Verifier, Ability::ViewAudit, false],
            'supervisor gives second approval' => [UserRole::Supervisor, Ability::GiveSecondApproval, true],
            'supervisor views audit' => [UserRole::Supervisor, Ability::ViewAudit, true],
            'supervisor cannot run evaluation' => [UserRole::Supervisor, Ability::RunEvaluation, false],
            'supervisor cannot reset demo' => [UserRole::Supervisor, Ability::ResetDemo, false],
            'admin runs evaluation' => [UserRole::Admin, Ability::RunEvaluation, true],
            'admin resets demo' => [UserRole::Admin, Ability::ResetDemo, true],
            'admin runs agent' => [UserRole::Admin, Ability::RunAgent, true],
        ];
    }

    #[DataProvider('matrix')]
    public function test_role_matrix(UserRole $role, Ability $ability, bool $allowed): void
    {
        $user = User::factory()->role($role)->create();

        $this->assertSame($allowed, Gate::forUser($user)->allows($ability->value));
    }
}
