<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Models\SalesTransaction;
use App\Models\StockAlert;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use App\Services\SupplyChainService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class OwnerDashboardController extends Controller
{
    public function __construct(
        private readonly ReservationBookingService $bookingService,
        private readonly PartnershipTriageService $partnershipService,
        private readonly SupplyChainService $supplyChainService,
    ) {}

    public function index(): View
    {
        $this->bookingService->purgeExpiredUnconfirmedBookings();
        $this->partnershipService->expireOverduePartnerships();
        $this->supplyChainService->expireOverdueSupplierOrders();

        $latestRun = ForecastRun::query()
            ->where('status', 'completed')
            ->latest('run_at')
            ->first();

        $revenueForecasts30d = collect();
        if ($latestRun) {
            $revenueForecasts30d = ForecastResult::query()
                ->where('forecast_run_id', $latestRun->id)
                ->where('target_type', 'revenue')
                ->whereNull('target_id')
                ->orderBy('forecast_date')
                ->limit(30)
                ->get();
        }

        $projectedRevenue30d = (float) $revenueForecasts30d->sum('q50');
        $projectedRevenueQ90 = (float) $revenueForecasts30d->sum('q90');

        // Anchor actual history cleanly to the day before first forecast date
        $latestSaleAt = SalesTransaction::query()->max('sold_at');
        if ($revenueForecasts30d->isNotEmpty()) {
            $historyEnd = Carbon::parse($revenueForecasts30d->first()->forecast_date)->subDay()->endOfDay();
        } elseif ($latestSaleAt) {
            $historyEnd = Carbon::parse($latestSaleAt)->endOfDay();
        } else {
            $historyEnd = now()->endOfDay();
        }

        // Fetch 8 weeks (56 days) of sales once for 30d KPIs, 14d fan chart, 8w combo chart, menu doughnut & engineering bubble
        $eightWeeksStart = $historyEnd->copy()->subDays(55)->startOfDay();
        $sales56d = SalesTransaction::query()
            ->with('menuItem:id,name,category,display_category,cogs_idr,price_idr')
            ->whereBetween('sold_at', [$eightWeeksStart, $historyEnd])
            ->get(['menu_item_id', 'quantity', 'total_idr', 'sold_at']);

        $last30Start = $historyEnd->copy()->subDays(29)->startOfDay();
        $recentSales = $sales56d->filter(
            fn (SalesTransaction $tx): bool => Carbon::parse($tx->sold_at)->gte($last30Start)
        );

        $actualRevenue30d = (float) $recentSales->sum('total_idr');
        $totalCogs30d = (float) $recentSales->sum(
            fn (SalesTransaction $tx): float => (float) ($tx->menuItem?->cogs_idr ?? 0) * $tx->quantity
        );
        $grossMarginPct = $actualRevenue30d > 0
            ? round((($actualRevenue30d - $totalCogs30d) / $actualRevenue30d) * 100, 1)
            : null;

        $revenueDeltaPct = $actualRevenue30d > 0 && $projectedRevenue30d > 0
            ? round((($projectedRevenue30d - $actualRevenue30d) / $actualRevenue30d) * 100, 1)
            : null;

        // Chart 1: 14 days actual + 30 days forecast fan chart
        $historyStart = $historyEnd->copy()->subDays(13)->startOfDay();
        $salesByDate = $recentSales
            ->filter(fn (SalesTransaction $tx): bool => Carbon::parse($tx->sold_at)->gte($historyStart))
            ->groupBy(fn (SalesTransaction $tx): string => Carbon::parse($tx->sold_at)->toDateString())
            ->map(fn ($group): float => (float) $group->sum('total_idr'));

        $historicalLabels = [];
        $historicalValues = [];
        for ($i = 13; $i >= 0; $i--) {
            $date = $historyEnd->copy()->subDays($i)->toDateString();
            $historicalLabels[] = Carbon::parse($date)->translatedFormat('d M');
            $historicalValues[] = (float) ($salesByDate[$date] ?? 0);
        }

        $forecastLabels = $revenueForecasts30d
            ->map(fn (ForecastResult $r): string => Carbon::parse($r->forecast_date)->translatedFormat('d M'))
            ->values()
            ->all();

        $histCount = count($historicalLabels);
        $fcCount = count($forecastLabels);

        $chartPayload = [
            'labels' => array_merge($historicalLabels, $forecastLabels),
            'historical' => array_merge($historicalValues, array_fill(0, $fcCount, null)),
            'q10' => array_merge(array_fill(0, $histCount, null), $revenueForecasts30d->map(fn (ForecastResult $r): float => (float) $r->q10)->values()->all()),
            'q50' => array_merge(array_fill(0, $histCount, null), $revenueForecasts30d->map(fn (ForecastResult $r): float => (float) $r->q50)->values()->all()),
            'q90' => array_merge(array_fill(0, $histCount, null), $revenueForecasts30d->map(fn (ForecastResult $r): float => (float) $r->q90)->values()->all()),
        ];

        // Chart 2: Weekly Revenue vs Gross Margin % (last 8 weeks)
        $weeklyLabels = [];
        $weeklyRevenues = [];
        $weeklyMargins = [];
        for ($w = 7; $w >= 0; $w--) {
            $wEnd = $historyEnd->copy()->subDays($w * 7)->endOfDay();
            $wStart = $wEnd->copy()->subDays(6)->startOfDay();
            $bucket = $sales56d->filter(
                fn (SalesTransaction $tx): bool => Carbon::parse($tx->sold_at)->between($wStart, $wEnd)
            );
            $rev = (float) $bucket->sum('total_idr');
            $cogs = (float) $bucket->sum(
                fn (SalesTransaction $tx): float => (float) ($tx->menuItem?->cogs_idr ?? 0) * $tx->quantity
            );
            $weeklyLabels[] = $wStart->translatedFormat('d M');
            $weeklyRevenues[] = round($rev);
            $weeklyMargins[] = $rev > 0 ? round((($rev - $cogs) / $rev) * 100, 1) : 0;
        }
        $hasWeeklyData = array_sum($weeklyRevenues) > 0;
        $weeklyComboChart = [
            'labels' => $weeklyLabels,
            'revenues' => $weeklyRevenues,
            'margins' => $weeklyMargins,
            'hasData' => $hasWeeklyData,
            'summary' => $hasWeeklyData && $grossMarginPct !== null
                ? "Rata-rata margin kotor 30 hari terakhir berada di {$grossMarginPct}% dari total omset Rp ".number_format($actualRevenue30d, 0, ',', '.').'.'
                : null,
        ];

        // Chart 3 & 4: Menu Contribution (Doughnut) & Menu Engineering Matrix (Bubble) from 30d sales
        $menuStats = $recentSales
            ->groupBy('menu_item_id')
            ->map(function ($group): array {
                $item = $group->first()->menuItem;
                $qty = (int) $group->sum('quantity');
                $rev = (float) $group->sum('total_idr');
                $cogs = (float) ($item?->cogs_idr ?? 0) * $qty;
                $marginPct = $rev > 0 ? round((($rev - $cogs) / $rev) * 100, 1) : 0.0;

                return [
                    'name' => $item?->name ?? 'Menu #'.$group->first()->menu_item_id,
                    'qty' => $qty,
                    'revenue' => $rev,
                    'margin_pct' => $marginPct,
                ];
            })
            ->sortByDesc('revenue')
            ->values();

        // Chart 3: Top 5 menus + "Lainnya" doughnut
        $top5Share = $menuStats->take(5);
        $othersRev = (float) $menuStats->skip(5)->sum('revenue');
        $shareLabels = $top5Share->pluck('name')->all();
        $shareValues = $top5Share->pluck('revenue')->map(fn ($v) => round($v))->all();
        if ($othersRev > 0) {
            $shareLabels[] = 'Menu Lainnya';
            $shareValues[] = round($othersRev);
        }
        $topSharePct = $actualRevenue30d > 0 && $top5Share->isNotEmpty()
            ? round(($top5Share->first()['revenue'] / $actualRevenue30d) * 100, 1)
            : 0;
        $menuShareChart = [
            'labels' => $shareLabels,
            'values' => $shareValues,
            'hasData' => $menuStats->isNotEmpty(),
            'summary' => $top5Share->isNotEmpty()
                ? "Penyumbang omset terbesar: {$top5Share->first()['name']} ({$topSharePct}% dari total omset 30 hari)."
                : null,
        ];

        // Chart 4: Menu Engineering Bubble Matrix (top 12 menus)
        $bubbleSlice = $menuStats->take(12);
        $maxMenuRev = max(1.0, (float) ($bubbleSlice->max('revenue') ?? 1.0));
        $avgQty = $bubbleSlice->isNotEmpty() ? round((float) $bubbleSlice->avg('qty'), 1) : 0;
        $avgMargin = $bubbleSlice->isNotEmpty() ? round((float) $bubbleSlice->avg('margin_pct'), 1) : 0;

        $bubblePoints = $bubbleSlice->map(fn (array $m): array => [
            'x' => $m['qty'],
            'y' => $m['margin_pct'],
            'r' => max(6, min(18, (int) round(6 + ($m['revenue'] / $maxMenuRev) * 12))),
            'name' => $m['name'],
            'revenue' => round($m['revenue']),
        ])->all();

        $starCount = $bubbleSlice->filter(fn (array $m): bool => $m['qty'] >= $avgQty && $m['margin_pct'] >= $avgMargin)->count();
        $menuEngineeringChart = [
            'points' => $bubblePoints,
            'avgQty' => $avgQty,
            'avgMargin' => $avgMargin,
            'hasData' => $bubbleSlice->count() >= 2,
            'summary' => $bubbleSlice->count() >= 2
                ? "Terdapat {$starCount} menu unggulan (terjual di atas rata-rata {$avgQty} porsi dengan margin ≥ {$avgMargin}%). Ukuran gelembung menunjukkan besar omset."
                : null,
        ];

        // Chart 5: Supplier PO Pipeline (horizontal stacked bar)
        $poCounts = SupplierOrder::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $issueCount = (int) ($poCounts[SupplierOrder::STATUS_REJECTED_BY_SUPPLIER] ?? 0)
            + (int) ($poCounts[SupplierOrder::STATUS_EXPIRED_UNCONFIRMED] ?? 0);

        $poStages = collect([
            ['key' => 'draft', 'label' => 'Draf Menunggu ACC', 'count' => (int) ($poCounts[SupplierOrder::STATUS_DRAFT] ?? 0)],
            ['key' => 'sent_by_ai', 'label' => 'Terkirim ke Pemasok', 'count' => (int) ($poCounts[SupplierOrder::STATUS_SENT_BY_AI] ?? 0)],
            ['key' => 'confirmed_by_supplier', 'label' => 'Dikonfirmasi Pemasok', 'count' => (int) ($poCounts[SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER] ?? 0)],
            ['key' => 'delivered', 'label' => 'Sudah Diterima', 'count' => (int) ($poCounts[SupplierOrder::STATUS_DELIVERED] ?? 0)],
            ['key' => 'issue', 'label' => 'Ditolak / Kedaluwarsa', 'count' => $issueCount],
        ])->filter(fn (array $s): bool => $s['count'] > 0)->values()->all();

        $totalPos = array_sum(array_column($poStages, 'count'));
        $poPipelineChart = [
            'stages' => $poStages,
            'hasData' => $totalPos > 0,
            'summary' => $totalPos > 0
                ? "Total {$totalPos} pesanan pembelian (PO) tercatat: ".((int) ($poCounts[SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER] ?? 0)).' dikonfirmasi pemasok, '.((int) ($poCounts[SupplierOrder::STATUS_DELIVERED] ?? 0)).' sudah diterima.'
                : null,
        ];

        $stockAlerts = StockAlert::query()
            ->with(['ingredient.preferredSupplier', 'supplierOrders.supplier'])
            ->whereIn('status', [
                StockAlert::STATUS_NOTIFIED_OWNER,
                StockAlert::STATUS_PO_DISPATCHED,
                StockAlert::STATUS_CONFIRMED_BY_SUPPLIER,
            ])
            ->orderByRaw("CASE WHEN severity = 'critical' THEN 0 ELSE 1 END")
            ->latest()
            ->limit(6)
            ->get();

        $criticalAlertsCount = StockAlert::query()
            ->whereIn('status', [StockAlert::STATUS_NOTIFIED_OWNER, StockAlert::STATUS_PO_DISPATCHED])
            ->count();

        $activeSupplierOrdersCount = (int) ($poCounts[SupplierOrder::STATUS_DRAFT] ?? 0)
            + (int) ($poCounts[SupplierOrder::STATUS_SENT_BY_AI] ?? 0)
            + (int) ($poCounts[SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER] ?? 0);

        $confirmedSupplierOrdersCount = (int) ($poCounts[SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER] ?? 0);

        $pendingPartnershipsCount = PartnershipInquiry::query()
            ->whereIn('status', PartnershipInquiry::PENDING_OWNER_STATUSES)
            ->count();

        $pendingPartnerships = PartnershipInquiry::query()
            ->whereIn('status', PartnershipInquiry::PENDING_OWNER_STATUSES)
            ->orderByDesc('fit_score')
            ->limit(5)
            ->get();

        $todayConfirmedBookings = Reservation::query()
            ->whereBetween('start_time', [now()->startOfDay(), now()->endOfDay()])
            ->whereIn('status', ['confirmed', 'completed'])
            ->count();

        $supplierAccMessages = AppNotification::query()
            ->where('role_target', User::ROLE_OWNER)
            ->where('type', 'supplier_confirmed')
            ->latest()
            ->limit(5)
            ->get();

        $narrativeSummary = $this->buildExecutiveNarrative(
            revenueDeltaPct: $revenueDeltaPct,
            criticalAlertsCount: $criticalAlertsCount,
            pendingPartnershipCount: $pendingPartnershipsCount,
            hasForecast: $latestRun !== null,
        );

        return view('owner.dashboard', [
            'latestRun' => $latestRun,
            'projectedRevenue30d' => $projectedRevenue30d,
            'projectedRevenueQ90' => $projectedRevenueQ90,
            'actualRevenue30d' => $actualRevenue30d,
            'revenueDeltaPct' => $revenueDeltaPct,
            'grossMarginPct' => $grossMarginPct,
            'criticalAlertsCount' => $criticalAlertsCount,
            'activeSupplierOrdersCount' => $activeSupplierOrdersCount,
            'confirmedSupplierOrdersCount' => $confirmedSupplierOrdersCount,
            'stockAlerts' => $stockAlerts,
            'supplierAccMessages' => $supplierAccMessages,
            'pendingPartnerships' => $pendingPartnerships,
            'pendingPartnershipsCount' => $pendingPartnershipsCount,
            'todayConfirmedBookings' => $todayConfirmedBookings,
            'chartPayload' => $chartPayload,
            'weeklyComboChart' => $weeklyComboChart,
            'menuShareChart' => $menuShareChart,
            'menuEngineeringChart' => $menuEngineeringChart,
            'poPipelineChart' => $poPipelineChart,
            'narrativeSummary' => $narrativeSummary,
        ]);
    }

    private function buildExecutiveNarrative(?float $revenueDeltaPct, int $criticalAlertsCount, int $pendingPartnershipCount, bool $hasForecast): string
    {
        if (! $hasForecast) {
            return 'Belum ada hasil prediksi 30 hari bulan depan. Minta Manager memperbarui prediksi penjualan agar proyeksi omset dan peringatan stok terisi otomatis.';
        }

        $parts = [];
        if ($revenueDeltaPct !== null) {
            $sign = $revenueDeltaPct >= 0 ? '+' : '';
            $parts[] = "Perkiraan omset 30 hari ke depan berada pada tren {$sign}{$revenueDeltaPct}% dibandingkan 30 hari terakhir";
        }
        if ($criticalAlertsCount > 0) {
            $parts[] = "terdapat {$criticalAlertsCount} peringatan stok bahan baku bulan depan yang siap ditindaklanjuti ke pemasok";
        } else {
            $parts[] = 'seluruh proyeksi stok 30 hari berada dalam batas aman';
        }
        if ($pendingPartnershipCount > 0) {
            $parts[] = "serta {$pendingPartnershipCount} pengajuan kerja sama menunggu keputusan Anda";
        }

        return ucfirst(implode(', ', $parts)).'.';
    }
}
