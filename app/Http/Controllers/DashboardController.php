<?php

namespace App\Http\Controllers;

use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\SalesTransaction;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $latestRun = ForecastRun::query()
            ->where('status', 'completed')
            ->latest('run_at')
            ->first();

        $revenueForecasts = collect();
        if ($latestRun) {
            $revenueForecasts = ForecastResult::query()
                ->where('forecast_run_id', $latestRun->id)
                ->where('target_type', 'revenue')
                ->orderBy('forecast_date')
                ->limit(14)
                ->get();
        }

        $projectedRevenue7d = (float) $revenueForecasts->take(7)->sum('q50');
        $projectedRevenue14d = (float) $revenueForecasts->take(14)->sum('q50');

        // Historical daily revenue (last 14 days)
        $historyStart = now()->subDays(13)->startOfDay();
        $salesByDate = SalesTransaction::query()
            ->where('sold_at', '>=', $historyStart)
            ->get(['sold_at', 'total_idr'])
            ->groupBy(fn (SalesTransaction $tx): string => Carbon::parse($tx->sold_at)->toDateString())
            ->map(fn ($group): float => (float) $group->sum('total_idr'));

        $historicalLabels = [];
        $historicalValues = [];
        for ($i = 13; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $historicalLabels[] = Carbon::parse($date)->translatedFormat('d M');
            $historicalValues[] = (float) ($salesByDate[$date] ?? 0);
        }

        $forecastLabels = $revenueForecasts->map(
            fn (ForecastResult $r): string => Carbon::parse($r->forecast_date)->translatedFormat('d M')
        )->values()->all();

        $forecastQ10 = $revenueForecasts->map(fn (ForecastResult $r): float => (float) $r->q10)->values()->all();
        $forecastQ50 = $revenueForecasts->map(fn (ForecastResult $r): float => (float) $r->q50)->values()->all();
        $forecastQ90 = $revenueForecasts->map(fn (ForecastResult $r): float => (float) $r->q90)->values()->all();

        $chartLabels = array_merge($historicalLabels, $forecastLabels);
        $histCount = count($historicalLabels);
        $fcCount = count($forecastLabels);

        $chartPayload = [
            'labels' => $chartLabels,
            'historical' => array_merge($historicalValues, array_fill(0, $fcCount, null)),
            'q10' => array_merge(array_fill(0, $histCount, null), $forecastQ10),
            'q50' => array_merge(array_fill(0, $histCount, null), $forecastQ50),
            'q90' => array_merge(array_fill(0, $histCount, null), $forecastQ90),
        ];

        // Critical ingredients (stock <= reorder_point)
        $criticalIngredients = Ingredient::query()
            ->with('preferredSupplier')
            ->where('is_active', true)
            ->whereColumn('current_stock', '<=', 'reorder_point')
            ->orderByRaw('CASE WHEN reorder_point > 0 THEN current_stock / reorder_point ELSE 1 END ASC')
            ->get();

        // Estimate daily usage for critical ingredients (from latest forecast or 14-day out movements)
        $avgForecastByIngredient = collect();
        if ($latestRun) {
            $avgForecastByIngredient = ForecastResult::query()
                ->where('forecast_run_id', $latestRun->id)
                ->where('target_type', 'ingredient')
                ->whereIn('target_id', $criticalIngredients->pluck('id'))
                ->get()
                ->groupBy('target_id')
                ->map(fn ($rows): float => (float) $rows->avg('q50'));
        }

        $outMovementsByIngredient = StockMovement::query()
            ->whereIn('ingredient_id', $criticalIngredients->pluck('id'))
            ->whereIn('movement_type', ['out', 'waste'])
            ->where('occurred_at', '>=', now()->subDays(14))
            ->get(['ingredient_id', 'quantity_delta'])
            ->groupBy('ingredient_id')
            ->map(fn ($rows): float => abs((float) $rows->sum('quantity_delta')) / 14);

        $criticalItems = $criticalIngredients->map(function (Ingredient $ing) use ($avgForecastByIngredient, $outMovementsByIngredient): array {
            $dailyUsage = (float) ($avgForecastByIngredient[$ing->id] ?? $outMovementsByIngredient[$ing->id] ?? 0);
            $daysRemaining = $dailyUsage > 0
                ? round((float) $ing->current_stock / $dailyUsage, 1)
                : null;

            return [
                'ingredient' => $ing,
                'daily_usage' => $dailyUsage,
                'days_remaining' => $daysRemaining,
            ];
        });

        // Pending approvals & recent proposals
        $pendingCount = AgentActionProposal::query()
            ->where('status', 'pending_approval')
            ->count();

        $recentProposals = AgentActionProposal::query()
            ->latest()
            ->limit(5)
            ->get();

        // Agent status & average response time
        $avgLatencyMs = (int) round((float) (AgentAuditLog::query()->avg('execution_ms') ?? 0));
        $recentLogsCount = AgentAuditLog::query()
            ->where('created_at', '>=', now()->subDay())
            ->count();

        return view('dashboard.index', [
            'latestRun' => $latestRun,
            'projectedRevenue7d' => $projectedRevenue7d,
            'projectedRevenue14d' => $projectedRevenue14d,
            'criticalCount' => $criticalIngredients->count(),
            'criticalItems' => $criticalItems,
            'pendingCount' => $pendingCount,
            'recentProposals' => $recentProposals,
            'avgLatencyMs' => $avgLatencyMs,
            'recentLogsCount' => $recentLogsCount,
            'chartPayload' => $chartPayload,
        ]);
    }
}
