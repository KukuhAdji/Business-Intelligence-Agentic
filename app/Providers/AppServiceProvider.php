<?php

namespace App\Providers;

use App\Contracts\AiServiceInterface;
use App\Models\AgentActionProposal;
use App\Services\AI\HttpAiService;
use App\Services\AI\MockAiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AiServiceInterface::class, function ($app) {
            return match (config('services.ai.driver', 'mock')) {
                'http' => $app->make(HttpAiService::class),
                default => $app->make(MockAiService::class),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.app', function ($view): void {
            $driver = config('services.ai.driver', 'mock');

            $aiHealth = Cache::remember("brise.ai_health.{$driver}", now()->addSeconds(15), function () use ($driver): array {
                try {
                    $result = app(AiServiceInterface::class)->healthCheck();

                    return [
                        'ai_connected' => (bool) ($result['ai_connected'] ?? false),
                        'driver' => (string) ($result['driver'] ?? $driver),
                        'status' => ($result['ai_connected'] ?? false)
                            ? ($driver === 'mock' ? 'mock' : 'online')
                            : 'offline',
                        'message' => (string) ($result['message'] ?? 'Status layanan AI tidak diketahui.'),
                    ];
                } catch (Throwable) {
                    return [
                        'ai_connected' => false,
                        'driver' => (string) $driver,
                        'status' => 'offline',
                        'message' => 'Layanan AI sedang tidak terhubung.',
                    ];
                }
            });

            $pendingProposalsCount = AgentActionProposal::query()
                ->where('status', 'pending_approval')
                ->count();

            $view->with([
                'aiHealth' => $aiHealth,
                'pendingProposalsCount' => $pendingProposalsCount,
                'demoMode' => (bool) config('app.demo_mode', false),
            ]);
        });
    }
}
