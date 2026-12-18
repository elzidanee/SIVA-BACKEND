<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\Ability;
use App\Http\Controllers\Controller;
use App\Jobs\ResetDemo;
use App\Support\Exceptions\DemoResetDisabledException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class DemoResetController extends Controller
{
    /**
     * Queue a reset of the demo data (admin only, and only when ALLOW_DEMO_RESET=true).
     * Accounts and tokens are kept; claims, runs, proposals, decisions and the audit log
     * start over in one transaction, so requests made meanwhile wait (about a minute).
     *
     * @throws DemoResetDisabledException
     */
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize(Ability::ResetDemo->value);

        if (! (bool) config('siva.demo.allow_reset')) {
            throw DemoResetDisabledException::create();
        }

        ResetDemo::dispatch($request->user()->id);

        return new JsonResponse(['status' => 'queued'], 202);
    }
}
