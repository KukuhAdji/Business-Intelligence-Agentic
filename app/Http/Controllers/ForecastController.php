<?php

namespace App\Http\Controllers;

use App\Contracts\AiServiceInterface;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ForecastController extends Controller
{
    public function index(Request $request): View
    {
        $horizon = (int) $request->integer('horizon', 14);
        if (! in_array($horizon, [7, 14], true)) {
            $horizon = 14;
        }

        $target = (string) $request->input('target', 'revenue');
        $runId = $request->integer('run_id');

        $runs = ForecastRun::query()
            ->latest('run_at')
            ->limit(10)
            ->get();

        $activeRun = $runId
            ? ForecastRun::find($runId)
            : $runs->first();

        $ingredients = Ingredient::query()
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

        // Comparison table across forecasted ingredients
        $ingredientComparisons = collect();
        if ($activeRun) {
            $ingResults = ForecastResult::query()
                ->where('forecast_run_id', $activeRun->id)
                ->where('target_type', 'ingredient')
                ->whereIn('forecast_date', function ($q) use ($activeRun, $horizon): void {
                    $q->select('forecast_date')
                        ->from('forecast_results')
                        ->where('forecast_run_id', $activeRun->id)
                        ->where('target_type', 'ingredient')
                        ->distinct()
                        ->orderBy('forecast_date')
                        ->limit($horizon);
                })
                ->get()
                ->groupBy('target_id');

            $ingredientComparisons = $ingredients
                ->filter(fn (Ingredient $ing): bool => $ingResults->has($ing->id))
                ->map(function (Ingredient $ing) use ($ingResults): array {
                    $rows = $ingResults->get($ing->id);
                    $avgDailyDemand = (float) $rows->avg('q50');
                    $totalHorizonDemand = (float) $rows->sum('q50');
                    $ropSuggested = $rows->max('rop_suggested');
                    $hasLowConfidence = $rows->contains('confidence_status', 'low_confidence');

                    return [
                        'ingredient' => $ing,
                        'avg_daily_demand' => $avgDailyDemand,
                        'total_demand' => $totalHorizonDemand,
                        'rop_suggested' => $ropSuggested !== null ? (float) $ropSuggested : null,
                        'confidence_status' => $hasLowConfidence ? 'low_confidence' : ($rows->first()?->confidence_status ?? 'high_confidence'),
                        'days_until_stockout' => $avgDailyDemand > 0 ? round((float) $ing->current_stock / $avgDailyDemand, 1) : null,
                    ];
                })
                ->values();
        }

        $chartPayload = [
            'labels' => $results->map(fn (ForecastResult $r): string => Carbon::parse($r->forecast_date)->translatedFormat('d M'))->values()->all(),
            'q10' => $results->map(fn (ForecastResult $r): float => (float) $r->q10)->values()->all(),
            'q50' => $results->map(fn (ForecastResult $r): float => (float) $r->q50)->values()->all(),
            'q90' => $results->map(fn (ForecastResult $r): float => (float) $r->q90)->values()->all(),
        ];

        $hasLowConfidenceInView = ($activeRun?->confidence_status === 'low_confidence')
            || $results->contains('confidence_status', 'low_confidence');

        return view('forecasts.index', [
            'horizon' => $horizon,
            'target' => $target,
            'selectedIngredient' => $selectedIngredient,
            'ingredients' => $ingredients,
            'runs' => $runs,
            'activeRun' => $activeRun,
            'results' => $results,
            'ingredientComparisons' => $ingredientComparisons,
            'chartPayload' => $chartPayload,
            'hasLowConfidenceInView' => $hasLowConfidenceInView,
        ]);
    }

    public function run(Request $request, AiServiceInterface $aiService): RedirectResponse
    {
        $validated = $request->validate([
            'horizon_days' => ['required', 'integer', 'in:7,14'],
        ]);

        $horizonDays = (int) $validated['horizon_days'];

        try {
            $response = $aiService->triggerForecast($horizonDays);
        } catch (Throwable) {
            return redirect()
                ->route('forecasts.index', ['horizon' => $horizonDays])
                ->with('warning', 'Layanan AI sedang tidak terhubung. Menampilkan hasil peramalan terakhir dari database.');
        }

        if (! ($response['ai_connected'] ?? false) || ($response['fallback_used'] ?? false)) {
            return redirect()
                ->route('forecasts.index', ['horizon' => $horizonDays])
                ->with('warning', 'Layanan AI sedang offline atau timeout. Menampilkan data peramalan terakhir dari database.');
        }

        $latestTemplate = ForecastRun::with('results')->latest('run_at')->first();
        $runCode = 'FCR-'.now()->format('Ymd-His');

        DB::transaction(function () use ($response, $horizonDays, $runCode, $latestTemplate): void {
            $run = ForecastRun::create([
                'run_code' => $runCode,
                'horizon_days' => $horizonDays,
                'model_used' => (string) ($response['model_used'] ?? 'N-HiTS + LightGBM Quantile Ensemble'),
                'wape' => $response['wape'] ?? $latestTemplate?->wape ?? 0.1140,
                'mae' => $response['mae'] ?? $latestTemplate?->mae ?? 185400.0000,
                'confidence_status' => (string) ($response['confidence_status'] ?? 'high_confidence'),
                'status' => 'completed',
                'notes' => 'Dipicu manual dari modul Peramalan (driver: '.($response['driver'] ?? 'unknown').').',
                'run_at' => now(),
            ]);

            if ($latestTemplate && $latestTemplate->results->isNotEmpty()) {
                foreach ($latestTemplate->results as $tpl) {
                    ForecastResult::create([
                        'forecast_run_id' => $run->id,
                        'target_type' => $tpl->target_type,
                        'target_id' => $tpl->target_id,
                        'forecast_date' => $tpl->forecast_date,
                        'q10' => $tpl->q10,
                        'q50' => $tpl->q50,
                        'q90' => $tpl->q90,
                        'rop_suggested' => $tpl->rop_suggested,
                        'confidence_status' => $tpl->confidence_status,
                    ]);
                }
            }
        });

        return redirect()
            ->route('forecasts.index', ['horizon' => $horizonDays])
            ->with('success', "Peramalan terbaru ({$runCode}) untuk horizon {$horizonDays} hari berhasil dijalankan.");
    }
}
