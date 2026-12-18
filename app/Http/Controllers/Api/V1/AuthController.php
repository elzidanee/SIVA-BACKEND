<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Auth\LoginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AuthController extends Controller
{
    public function __construct(private readonly LoginService $loginService) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->loginService->login(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        /** @body array{token: string, user: UserResource} */
        return new JsonResponse([
            'token' => $result['token'],
            'user' => (new UserResource($result['user']))->resolve($request),
        ]);
    }

    public function logout(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $this->loginService->logout($user);

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
