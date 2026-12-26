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
use Illuminate\Support\Facades\DB;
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

        // Anchor 14-day historical window strictly to the day before first forecast date
        // so actual and N-HiTS forecast connect seamlessly with zero date overlap or Rp 0 cliff.
        $latestSaleAt = SalesTransaction::query()->max('sold_at');
        if ($results->isNotEmpty()) {
            $historyEnd = Carbon::parse($results->first()->forecast_date)->subDay()->endOfDay();
        } elseif ($latestSaleAt) {
            $historyEnd = Carbon::parse($latestSaleAt)->endOfDay();
        } else {
            $historyEnd = now()->endOfDay();
        }
        $historyStart = $historyEnd->copy()->subDays(13)->startOfDay();

        $historicalLabels = [];
        $historicalValues = [];

        if ($targetType === 'revenue') {
            $salesByDate = SalesTransaction::query()
                ->whereBetween('sold_at', [$historyStart, $historyEnd])
                ->get(['sold_at', 'total_idr'])
                ->groupBy(fn (SalesTransaction $tx): string => Carbon::parse($tx->sold_at)->toDateString())
                ->map(fn ($group): float => (float) $group->sum('total_idr'));

            for ($i = 13; $i >= 0; $i--) {
                $date = $historyEnd->copy()->subDays($i)->toDateString();
                $historicalLabels[] = Carbon::parse($date)->translatedFormat('d M');
                $historicalValues[] = (float) ($salesByDate[$date] ?? 0);
            }
        } elseif ($selectedIngredient !== null) {
            $bomUsageByDate = DB::table('sales_transactions as st')
                ->join('recipe_bom as rb', 'rb.menu_item_id', '=', 'st.menu_item_id')
                ->where('rb.ingredient_id', $selectedIngredient->id)
                ->whereBetween('st.sold_at', [$historyStart, $historyEnd])
                ->get(['st.sold_at', 'st.quantity', 'rb.quantity_required'])
                ->groupBy(fn ($row): string => Carbon::parse($row->sold_at)->toDateString())
                ->map(fn ($group): float => (float) $group->sum(fn ($r): float => (float) $r->quantity * (float) $r->quantity_required));

            for ($i = 13; $i >= 0; $i--) {
                $date = $historyEnd->copy()->subDays($i)->toDateString();
                $historicalLabels[] = Carbon::parse($date)->translatedFormat('d M');
                $historicalValues[] = round((float) ($bomUsageByDate[$date] ?? 0), 3);
            }
        }

        $forecastLabels = $results->map(fn (ForecastResult $r): string => Carbon::parse($r->forecast_date)->translatedFormat('d M'))->values()->all();
        $fcCount = count($forecastLabels);
        $histCount = count($historicalLabels);

        $ropSuggestedLine = $selectedIngredient && $results->isNotEmpty()
            ? (float) ($results->first()->rop_suggested ?? $selectedIngredient->reorder_point)
            : ($selectedIngredient ? (float) $selectedIngredient->reorder_point : null);

        $chartPayload = [
            'labels' => array_merge($historicalLabels, $forecastLabels),
            'historical' => array_merge($historicalValues, array_fill(0, $fcCount, null)),
            'q10' => array_merge(array_fill(0, $histCount, null), $results->map(fn (ForecastResult $r): float => (float) $r->q10)->values()->all()),
            'q50' => array_merge(array_fill(0, $histCount, null), $results->map(fn (ForecastResult $r): float => (float) $r->q50)->values()->all()),
            'q90' => array_merge(array_fill(0, $histCount, null), $results->map(fn (ForecastResult $r): float => (float) $r->q90)->values()->all()),
            'rop_line' => $ropSuggestedLine,
            'current_rop' => $selectedIngredient ? (float) $selectedIngredient->reorder_point : null,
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
                    $rows = $ingResults->get($ing->id)->take($horizon)->values();
                    $totalQ50 = (float) $rows->sum('q50');
                    $totalQ90 = (float) $rows->sum('q90');
                    $avgDaily = (float) $rows->avg('q50');
                    $ropSuggested = $rows->max('rop_suggested');
                    $hasLowConfidence = $rows->contains('confidence_status', 'low_confidence');
                    $hasMedConfidence = $rows->contains('confidence_status', 'medium_confidence');
                    $confStatus = $hasLowConfidence
                        ? 'low_confidence'
                        : ($hasMedConfidence ? 'medium_confidence' : ($rows->first()?->confidence_status ?? 'high_confidence'));

                    // Cumulative q50 stockout projection matching Supply Chain Agent exactly.
                    $currentStock = (float) $ing->current_stock;
                    $cum = 0.0;
                    $stockoutDate = null;
                    $daysRemaining = null;
                    foreach ($rows as $idx => $r) {
                        $cum += (float) $r->q50;
                        if ($cum >= $currentStock) {
                            $stockoutDate = Carbon::parse($r->forecast_date);
                            $daysRemaining = $idx + 1;
                            break;
                        }
                    }

                    $deficit = max(0.0, $totalQ50 - $currentStock);

                    return [
                        'ingredient' => $ing,
                        'avg_daily_demand' => $avgDaily,
                        'total_q50' => $totalQ50,
                        'total_q90' => $totalQ90,
                        'deficit_qty' => $deficit,
                        'rop_suggested' => $ropSuggested !== null ? (float) $ropSuggested : null,
                        'confidence_status' => $confStatus,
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

        $viewConfidenceStatus = 'high_confidence';
        if (($activeRun?->confidence_status === 'low_confidence' && $targetType === 'revenue') || $results->contains('confidence_status', 'low_confidence')) {
            $viewConfidenceStatus = 'low_confidence';
        } elseif (($activeRun?->confidence_status === 'medium_confidence' && $targetType === 'revenue') || $results->contains('confidence_status', 'medium_confidence')) {
            $viewConfidenceStatus = 'medium_confidence';
        }

        $hasLowConfidenceInView = $viewConfidenceStatus === 'low_confidence';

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
            'viewConfidenceStatus' => $viewConfidenceStatus,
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
        $modelUsed = (string) ($response['model_used'] ?? 'N-HiTS Ensemble');
        $alertsCreated = (int) ($response['alerts_created'] ?? 0);
        $alertsUpdated = (int) ($response['alerts_updated'] ?? 0);
        $ordersDispatched = (int) ($response['orders_auto_dispatched'] ?? 0);

        $msg = "Analisa {$modelUsed} {$horizonDays} hari ({$runCode}) selesai. ";
        if ($alertsCreated > 0) {
            $msg .= "{$alertsCreated} peringatan stok baru dikirim ke Pemilik";
            if ($ordersDispatched > 0) {
                $msg .= " ({$ordersDispatched} PO rutin langsung dikirim AI ke mitra pemasok).";
            } else {
                $msg .= ' untuk ditindaklanjuti.';
            }
        } elseif ($alertsUpdated > 0) {
            $msg .= "{$alertsUpdated} peringatan stok aktif diperbarui sesuai proyeksi N-HiTS terbaru tanpa membuat duplikat PO.";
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
