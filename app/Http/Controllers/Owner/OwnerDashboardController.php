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

        // Anchor 30d & 14d actual history cleanly to the day before first forecast date (zero date overlap / Rp 0 cliff).
        $latestSaleAt = SalesTransaction::query()->max('sold_at');
        if ($revenueForecasts30d->isNotEmpty()) {
            $historyEnd = Carbon::parse($revenueForecasts30d->first()->forecast_date)->subDay()->endOfDay();
        } elseif ($latestSaleAt) {
            $historyEnd = Carbon::parse($latestSaleAt)->endOfDay();
        } else {
            $historyEnd = now()->endOfDay();
        }

        $last30Start = $historyEnd->copy()->subDays(29)->startOfDay();
        $recentSales = SalesTransaction::query()
            ->with('menuItem:id,cogs_idr')
            ->whereBetween('sold_at', [$last30Start, $historyEnd])
            ->get(['menu_item_id', 'quantity', 'total_idr', 'sold_at']);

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

        // Chart payload: 14 days actual ending strictly before forecast start + 30 days N-HiTS quantiles.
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

        $activeSupplierOrdersCount = SupplierOrder::query()
            ->whereIn('status', [SupplierOrder::STATUS_DRAFT, SupplierOrder::STATUS_SENT_BY_AI, SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER])
            ->count();

        $confirmedSupplierOrdersCount = SupplierOrder::query()
            ->where('status', SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER)
            ->count();

        $pendingPartnerships = PartnershipInquiry::query()
            ->whereIn('status', ['new', 'clarification_pending', 'pending_decision'])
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
            pendingPartnershipCount: $pendingPartnerships->count(),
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
            'todayConfirmedBookings' => $todayConfirmedBookings,
            'chartPayload' => $chartPayload,
            'narrativeSummary' => $narrativeSummary,
        ]);
    }

    private function buildExecutiveNarrative(?float $revenueDeltaPct, int $criticalAlertsCount, int $pendingPartnershipCount, bool $hasForecast): string
    {
        if (! $hasForecast) {
            return 'Belum ada hasil analisa N-HiTS 30 hari bulan depan. Minta Manager menjalankan olahan analisa N-HiTS agar peringatan stok dan proyeksi omset terisi otomatis.';
        }

        $parts = [];
        if ($revenueDeltaPct !== null) {
            $sign = $revenueDeltaPct >= 0 ? '+' : '';
            $parts[] = "Proyeksi N-HiTS 30 hari ke depan berada pada tren {$sign}{$revenueDeltaPct}% dibandingkan 30 hari terakhir";
        }
        if ($criticalAlertsCount > 0) {
            $parts[] = "terdapat {$criticalAlertsCount} peringatan stok bahan baku bulan depan yang siap ditindaklanjuti ke mitra pemasok";
        } else {
            $parts[] = 'seluruh proyeksi stok 30 hari berada dalam batas aman';
        }
        if ($pendingPartnershipCount > 0) {
            $parts[] = "serta {$pendingPartnershipCount} pengajuan kerja sama acara menunggu keputusan Anda";
        }

        return ucfirst(implode(', ', $parts)).'.';
    }
}
