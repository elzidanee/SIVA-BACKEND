<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BatchController;
use App\Http\Controllers\Api\V1\ClaimController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DemoResetController;
use App\Http\Controllers\Api\V1\EvaluationController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ProposalController;
use App\Http\Controllers\Api\V1\RunController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('health');

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('auth.login');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('/me', [AuthController::class, 'me'])->name('me');

    Route::get('/claims', [ClaimController::class, 'index'])->name('claims.index');
    Route::get('/claims/{claim}', [ClaimController::class, 'show'])->whereNumber('claim')->name('claims.show');
    Route::get('/claims/{claim}/findings', [ClaimController::class, 'findings'])->whereNumber('claim')->name('claims.findings');
    Route::get('/claims/{claim}/memo', [ClaimController::class, 'memo'])->whereNumber('claim')->name('claims.memo');
    Route::get('/claims/{claim}/proposals', [ClaimController::class, 'proposals'])->whereNumber('claim')->name('claims.proposals');
    Route::post('/claims/{claim}/runs', [ClaimController::class, 'startRun'])
        ->whereNumber('claim')
        ->middleware('throttle:sensitive')
        ->name('claims.runs.store');

    Route::get('/runs/{run}', [RunController::class, 'show'])->whereNumber('run')->name('runs.show');

    Route::get('/batch/lane-a', [BatchController::class, 'laneA'])->name('batch.lane-a');
    Route::post('/batch/lane-a/proposals', [BatchController::class, 'propose'])
        ->middleware('throttle:sensitive')
        ->name('batch.lane-a.proposals');

    Route::get('/evaluation/latest', [EvaluationController::class, 'latest'])->name('evaluation.latest');
    Route::post('/evaluation/run', [EvaluationController::class, 'run'])
        ->middleware('throttle:sensitive')
        ->name('evaluation.run');

    Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');

    Route::post('/proposals/{proposal}/approve', [ProposalController::class, 'approve'])
        ->whereNumber('proposal')
        ->middleware('throttle:sensitive')
        ->name('proposals.approve');

    Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
    Route::get('/audit/verify', [AuditController::class, 'verify'])->name('audit.verify');

    Route::post('/admin/demo/reset', DemoResetController::class)
        ->middleware('throttle:sensitive')
        ->name('admin.demo.reset');
});
