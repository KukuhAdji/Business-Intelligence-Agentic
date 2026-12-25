<?php

namespace App\Http\Controllers\Manager;

use App\Contracts\AiServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\SalesTransaction;
use App\Models\StockAlert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

class ManagerForecastController extends Controller
{
    public function index(Request $request): View
    {
        $horizon = (int) $request->integer('horizon', 30);
        if (! in_array($horizon, [7, 14, 30], true)) {
            $horizon = 30;
        }

        $target = (string) $request->input('target', 'revenue');
        $runId = $request->integer('run_id');

        $runs = ForecastRun::query()
            ->with('triggerUser')
            ->latest('run_at')
            ->limit(12)
            ->get();

        $activeRun = $runId ? ForecastRun::with('triggerUser')->find($runId) : $runs->first();

        $ingredients = Ingredient::query()
            ->with('preferredSupplier')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $selectedIngredient = null;
        $targetType = 'revenue';
        $targetId = null;

        if ($target !== 'revenue' && str_starts_with($target, 'ingredient:')) {
            $id = (int) substr($target, strlen('ingredient:'));
            $selectedIngredient = $ingredients->firstWhere('id', $id);
            if ($selectedIngredient) {
                $targetType = 'ingredient';
                $targetId = $selectedIngredient->id;
            } else {
                $target = 'revenue';
            }
        }

        $results = collect();
        if ($activeRun) {
            $query = ForecastResult::query()
                ->where('forecast_run_id', $activeRun->id)
                ->where('target_type', $targetType);

            if ($targetId !== null) {
                $query->where('target_id', $targetId);
            } else {
                $query->whereNull('target_id');
            }

            $results = $query->orderBy('forecast_date')
                ->limit($horizon)
                ->get();
        }

        // Historical 14-day line for revenue view so actual seamlessly connects to N-HiTS 30d forecast.
        $historicalLabels = [];
        $historicalValues = [];
        if ($targetType === 'revenue') {
            $historyStart = now()->subDays(13)->startOfDay();
            $salesByDate = SalesTransaction::query()
                ->where('sold_at', '>=', $historyStart)
                ->get(['sold_at', 'total_idr'])
                ->groupBy(fn (SalesTransaction $tx): string => Carbon::parse($tx->sold_at)->toDateString())
                ->map(fn ($group): float => (float) $group->sum('total_idr'));

            for ($i = 13; $i >= 0; $i--) {
                $date = now()->subDays($i)->toDateString();
                $historicalLabels[] = Carbon::parse($date)->translatedFormat('d M');
                $historicalValues[] = (float) ($salesByDate[$date] ?? 0);
            }
        }

        $forecastLabels = $results->map(fn (ForecastResult $r): string => Carbon::parse($r->forecast_date)->translatedFormat('d M'))->values()->all();
        $fcCount = count($forecastLabels);
        $histCount = count($historicalLabels);

        $chartPayload = [
            'labels' => array_merge($historicalLabels, $forecastLabels),
            'historical' => array_merge($historicalValues, array_fill(0, $fcCount, null)),
            'q10' => array_merge(array_fill(0, $histCount, null), $results->map(fn (ForecastResult $r): float => (float) $r->q10)->values()->all()),
            'q50' => array_merge(array_fill(0, $histCount, null), $results->map(fn (ForecastResult $r): float => (float) $r->q50)->values()->all()),
            'q90' => array_merge(array_fill(0, $histCount, null), $results->map(fn (ForecastResult $r): float => (float) $r->q90)->values()->all()),
            'rop_line' => $selectedIngredient ? (float) $selectedIngredient->reorder_point : null,
        ];

        $ingredientComparisons = collect();
        $alertsByIngredient = collect();

        if ($activeRun) {
            $alertsByIngredient = StockAlert::query()
                ->with(['supplierOrders.supplier'])
                ->where('forecast_run_id', $activeRun->id)
                ->get()
                ->keyBy('ingredient_id');

            $ingResults = ForecastResult::query()
                ->where('forecast_run_id', $activeRun->id)
                ->where('target_type', 'ingredient')
                ->orderBy('forecast_date')
                ->get()
                ->groupBy('target_id');

            $ingredientComparisons = $ingredients
                ->filter(fn (Ingredient $ing): bool => $ingResults->has($ing->id))
                ->map(function (Ingredient $ing) use ($ingResults, $horizon, $alertsByIngredient): array {
                    $rows = $ingResults->get($ing->id)->take($horizon);
                    $totalQ50 = (float) $rows->sum('q50');
                    $totalQ90 = (float) $rows->sum('q90');
                    $avgDaily = (float) $rows->avg('q50');
                    $ropSuggested = $rows->max('rop_suggested');
                    $hasLowConfidence = $rows->contains('confidence_status', 'low_confidence');

                    $daysRemaining = $avgDaily > 0 ? round((float) $ing->current_stock / $avgDaily, 1) : null;
                    $stockoutDate = $daysRemaining !== null ? now()->addDays((int) floor($daysRemaining)) : null;
                    $deficit = max(0.0, $totalQ50 - (float) $ing->current_stock);

                    return [
                        'ingredient' => $ing,
                        'avg_daily_demand' => $avgDaily,
                        'total_q50' => $totalQ50,
                        'total_q90' => $totalQ90,
                        'deficit_qty' => $deficit,
                        'rop_suggested' => $ropSuggested !== null ? (float) $ropSuggested : null,
                        'confidence_status' => $hasLowConfidence ? 'low_confidence' : ($rows->first()?->confidence_status ?? 'high_confidence'),
                        'days_until_stockout' => $daysRemaining,
                        'projected_stockout_date' => $stockoutDate,
                        'alert' => $alertsByIngredient->get($ing->id),
                    ];
                })
                ->sortByDesc('deficit_qty')
                ->values();
        }

        $activeAlerts = $activeRun
            ? StockAlert::query()
                ->with(['ingredient.preferredSupplier', 'supplierOrders.supplier'])
                ->where('forecast_run_id', $activeRun->id)
                ->orderByRaw("CASE WHEN severity = 'critical' THEN 0 ELSE 1 END")
                ->get()
            : collect();

        $hasLowConfidenceInView = ($activeRun?->confidence_status === 'low_confidence')
            || $results->contains('confidence_status', 'low_confidence');

        return view('manager.forecasts', [
            'horizon' => $horizon,
            'target' => $target,
            'selectedIngredient' => $selectedIngredient,
            'ingredients' => $ingredients,
            'runs' => $runs,
            'activeRun' => $activeRun,
            'results' => $results,
            'ingredientComparisons' => $ingredientComparisons,
            'activeAlerts' => $activeAlerts,
            'chartPayload' => $chartPayload,
            'hasLowConfidenceInView' => $hasLowConfidenceInView,
        ]);
    }

    public function run(Request $request, AiServiceInterface $aiService): RedirectResponse
    {
        $validated = $request->validate([
            'horizon_days' => ['required', 'integer', 'in:7,14,30'],
        ]);

        $horizonDays = (int) $validated['horizon_days'];

        try {
            $response = $aiService->runNhitsForecast(
                horizonDays: $horizonDays,
                ingredientIds: null,
                triggeredBy: $request->user()?->id,
            );
        } catch (Throwable) {
            return redirect()
                ->route('manager.forecasts.index', ['horizon' => $horizonDays])
                ->with('warning', 'Layanan FastAPI N-HiTS tidak dapat dihubungi. Menampilkan hasil peramalan terakhir dari Supabase PostgreSQL.');
        }

        if (! ($response['ai_connected'] ?? false) || ($response['fallback_used'] ?? false)) {
            return redirect()
                ->route('manager.forecasts.index', ['horizon' => $horizonDays])
                ->with('warning', (string) ($response['banner_message'] ?? 'Layanan FastAPI N-HiTS sedang offline atau timeout.'));
        }

        $runCode = (string) ($response['run_code'] ?? 'N-HiTS');
        $alertsCreated = (int) ($response['alerts_created'] ?? 0);
        $ordersDispatched = (int) ($response['orders_auto_dispatched'] ?? 0);

        $msg = "Analisa N-HiTS {$horizonDays} hari ({$runCode}) selesai. ";
        if ($alertsCreated > 0) {
            $msg .= "{$alertsCreated} peringatan stok bulan depan dikirim ke Pemilik";
            if ($ordersDispatched > 0) {
                $msg .= " dan {$ordersDispatched} PO rutin langsung dikirim AI ke mitra pemasok.";
            } else {
                $msg .= ' untuk ditindaklanjuti.';
            }
        } else {
            $msg .= 'Seluruh stok bahan baku mencukupi proyeksi periode ini.';
        }

        return redirect()
            ->route('manager.forecasts.index', [
                'horizon' => $horizonDays,
                'run_id' => $response['forecast_run_id'] ?? null,
            ])
            ->with('success', $msg);
    }

    public function evaluateAlerts(Request $request, AiServiceInterface $aiService): RedirectResponse
    {
        $runId = $request->integer('forecast_run_id') ?: ForecastRun::latest('run_at')->value('id');
        if (! $runId) {
            return back()->with('warning', 'Belum ada eksekusi N-HiTS untuk dievaluasi. Jalankan Analisa N-HiTS terlebih dahulu.');
        }

        $response = $aiService->evaluateSupplyChainAlerts($runId, $request->user()?->id);
        if (! ($response['ai_connected'] ?? false)) {
            return back()->with('warning', 'Layanan AI FastAPI belum terhubung sehingga evaluasi peringatan stok tidak dapat dijalankan.');
        }

        return back()->with('success', (string) ($response['message'] ?? 'Evaluasi peringatan stok bulan depan selesai dijalankan.'));
    }
}
