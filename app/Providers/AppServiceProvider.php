<?php

namespace App\Providers;

use App\Contracts\AiServiceInterface;
use App\Models\AppNotification;
use App\Models\StockAlert;
use App\Services\AI\HttpAiService;
use App\Services\AI\NvidiaAgenticAiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AiServiceInterface::class, function ($app): AiServiceInterface {
            $driver = strtolower((string) config('services.ai.driver', 'nvidia'));

            return $driver === 'fastapi'
                ? $app->make(HttpAiService::class)
                : $app->make(NvidiaAgenticAiService::class);
        });
    }

    public function boot(): void
    {
        View::composer('layouts.app', function ($view): void {
            $aiHealth = Cache::remember('brise.ai_health.fastapi', now()->addSeconds(10), function (): array {
                try {
                    $result = app(AiServiceInterface::class)->healthCheck();
                    $connected = (bool) ($result['ai_connected'] ?? false);
                    $healthy = $connected && ((string) ($result['status'] ?? 'healthy') === 'healthy');

                    return [
                        'ai_connected' => $connected,
                        'status' => $healthy ? 'online' : 'offline',
                        'nhits_artifact_loaded' => (bool) ($result['nhits_artifact_loaded'] ?? false),
                        'model' => (string) ($result['nhits_model'] ?? 'N-HiTS Ensemble'),
                        'llm_provider' => (string) ($result['llm_provider'] ?? 'FastAPI'),
                        'message' => (string) ($result['message'] ?? ($healthy ? 'Layanan AI FastAPI aktif.' : 'Gangguan koneksi layanan AI FastAPI.')),
                    ];
                } catch (Throwable) {
                    return [
                        'ai_connected' => false,
                        'status' => 'offline',
                        'model' => 'N-HiTS 30D',
                        'llm_provider' => 'FastAPI',
                        'message' => 'Gangguan koneksi layanan AI FastAPI.',
                    ];
                }
            });

            $user = Auth::user();
            $unreadNotifications = collect();
            $unreadNotificationCount = 0;

            if ($user) {
                $notifQuery = AppNotification::query()
                    ->where(function ($q) use ($user): void {
                        $q->where('recipient_id', $user->id)
                            ->orWhere(function ($q2) use ($user): void {
                                $q2->whereNull('recipient_id')
                                    ->where('role_target', $user->role);
                            });
                    })
                    ->latest();

                $unreadNotificationCount = (clone $notifQuery)->whereNull('read_at')->count();
                $unreadNotifications = $notifQuery->limit(8)->get();
            }

            $activeStockAlertCount = StockAlert::query()
                ->whereIn('status', [StockAlert::STATUS_NOTIFIED_OWNER, StockAlert::STATUS_PO_DISPATCHED])
                ->count();

            $view->with([
                'aiHealth' => $aiHealth,
                'unreadNotifications' => $unreadNotifications,
                'unreadNotificationCount' => $unreadNotificationCount,
                'activeStockAlertCount' => $activeStockAlertCount,
            ]);
        });
    }
}
