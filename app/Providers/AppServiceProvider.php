<?php

declare(strict_types=1);

namespace App\Providers;

use App\Agent\Llm\BudgetedClient;
use App\Agent\Llm\FakeClient;
use App\Agent\Llm\GeminiClient;
use App\Agent\Llm\LlmBudget;
use App\Agent\Llm\LlmClient;
use App\Agent\Llm\RecordingClient;
use App\Agent\Llm\ReplayClient;
use App\Agent\Planner\LlmPlanner;
use App\Agent\Planner\Planner;
use App\Agent\Planner\RulePlanner;
use App\Enums\Ability;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Planner::class, fn (): Planner => config('siva.agent.planner') === 'rule'
            ? $this->app->make(RulePlanner::class)
            : $this->app->make(LlmPlanner::class));

        $this->app->singleton(LlmBudget::class);

        $this->app->singleton(LlmClient::class, function (): LlmClient {
            $mode = (string) config('siva.llm.mode');

            $client = match ($mode) {
                'fake' => new FakeClient,
                'live' => new RecordingClient(GeminiClient::fromConfig()),
                'replay' => new ReplayClient((string) config('siva.llm.gemini.model')),
                default => throw new RuntimeException("LLM_MODE '{$mode}' tidak dikenal (fake, live, replay)."),
            };

            return new BudgetedClient($client, $this->app->make(LlmBudget::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();

        $this->registerAbilities();
        $this->registerRateLimiters();
    }

    private function registerAbilities(): void
    {
        foreach (Ability::cases() as $ability) {
            Gate::define(
                $ability->value,
                fn (User $user): bool => $user->hasRoleAtLeast($ability->minimumRole()),
            );
        }
    }

    private function registerRateLimiters(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(
            (int) config('siva.auth.login_attempts_per_minute'),
        )->by((string) $request->ip()));

        RateLimiter::for('sensitive', fn (Request $request): Limit => Limit::perMinute(30)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
