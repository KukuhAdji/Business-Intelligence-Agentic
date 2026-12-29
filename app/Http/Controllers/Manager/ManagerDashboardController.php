<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\CafeTable;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\Reservation;
use App\Models\SalesTransaction;
use App\Models\StockAlert;
use App\Models\SupplierOrder;
use App\Services\ReservationBookingService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ManagerDashboardController extends Controller
{
    public function __construct(
        private readonly ReservationBookingService $bookingService,
    ) {}

    public function index(): View
    {
        $this->bookingService->purgeExpiredUnconfirmedBookings();

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $yesterdayStart = now()->subDay()->startOfDay();
        $yesterdayEnd = now()->subDay()->endOfDay();

        // Fetch 14 days of sales once for KPIs + 7d comparison + peak hours + top 5 menus
        $fourteenDaysStart = now()->subDays(13)->startOfDay();
        $sales14d = SalesTransaction::query()
            ->with('menuItem:id,name')
            ->whereBetween('sold_at', [$fourteenDaysStart, $todayEnd])
            ->get(['menu_item_id', 'quantity', 'total_idr', 'sold_at']);

        $todaySales = $sales14d->filter(
            fn (SalesTransaction $tx): bool => Carbon::parse($tx->sold_at)->between($todayStart, $todayEnd)
        );
        $yesterdaySales = $sales14d->filter(
            fn (SalesTransaction $tx): bool => Carbon::parse($tx->sold_at)->between($yesterdayStart, $yesterdayEnd)
        );

        $todayRevenue = (int) $todaySales->sum('total_idr');
        $todaySalesCount = $todaySales->count();
        $yesterdayRevenue = (int) $yesterdaySales->sum('total_idr');
        $todayVsYesterdayPct = $yesterdayRevenue > 0
            ? round((($todayRevenue - $yesterdayRevenue) / $yesterdayRevenue) * 100, 1)
            : null;

        // Chart 1: 7-day revenue vs previous 7 days
        $salesByDate = $sales14d
            ->groupBy(fn (SalesTransaction $tx): string => Carbon::parse($tx->sold_at)->toDateString())
            ->map(fn ($group): float => (float) $group->sum('total_idr'));

        $rev7dLabels = [];
        $rev7dCurrent = [];
        $rev7dPrevious = [];
        for ($i = 6; $i >= 0; $i--) {
            $currDate = now()->subDays($i);
            $prevDate = now()->subDays($i + 7);
            $rev7dLabels[] = $currDate->translatedFormat('D, d M');
            $rev7dCurrent[] = (float) ($salesByDate[$currDate->toDateString()] ?? 0);
            $rev7dPrevious[] = (float) ($salesByDate[$prevDate->toDateString()] ?? 0);
        }
        $sumCurr7d = array_sum($rev7dCurrent);
        $sumPrev7d = array_sum($rev7dPrevious);
        $weekDeltaPct = $sumPrev7d > 0 ? round((($sumCurr7d - $sumPrev7d) / $sumPrev7d) * 100, 1) : null;

        $revenue7dChart = [
            'labels' => $rev7dLabels,
            'current' => $rev7dCurrent,
            'previous' => $rev7dPrevious,
            'hasData' => $sumCurr7d > 0 || $sumPrev7d > 0,
            'summary' => $weekDeltaPct !== null
                ? 'Total 7 hari terakhir Rp '.number_format($sumCurr7d, 0, ',', '.').' ('.($weekDeltaPct >= 0 ? '+' : '').$weekDeltaPct.'% dibanding minggu sebelumnya).'
                : ($sumCurr7d > 0 ? 'Total 7 hari terakhir Rp '.number_format($sumCurr7d, 0, ',', '.').'.' : null),
        ];

        // Chart 2: Peak hours today (08:00 - 22:00)
        $hourCounts = array_fill(8, 15, 0);
        $hourRevs = array_fill(8, 15, 0.0);
        foreach ($todaySales as $tx) {
            $h = (int) Carbon::parse($tx->sold_at)->format('G');
            if ($h >= 8 && $h <= 22) {
                $hourCounts[$h]++;
                $hourRevs[$h] += (float) $tx->total_idr;
            }
        }
        $peakHour = null;
        $peakCount = 0;
        foreach ($hourCounts as $h => $cnt) {
            if ($cnt > $peakCount) {
                $peakCount = $cnt;
                $peakHour = $h;
            }
        }
        $peakHoursChart = [
            'labels' => array_map(fn (int $h): string => sprintf('%02d:00', $h), array_keys($hourCounts)),
            'counts' => array_values($hourCounts),
            'revenues' => array_values($hourRevs),
            'hasData' => $peakCount > 0,
            'summary' => $peakHour !== null
                ? sprintf('Jam paling sibuk hari ini pukul %02d:00–%02d:59 dengan %d transaksi.', $peakHour, $peakHour, $peakCount)
                : null,
        ];

        // Chart 3: Top 5 best-selling menus (last 7 days)
        $sevenDaysStart = now()->subDays(6)->startOfDay();
        $topMenus = $sales14d
            ->filter(fn (SalesTransaction $tx): bool => Carbon::parse($tx->sold_at)->gte($sevenDaysStart))
            ->groupBy('menu_item_id')
            ->map(fn ($group) => [
                'name' => $group->first()->menuItem?->name ?? 'Menu #'.$group->first()->menu_item_id,
                'qty' => (int) $group->sum('quantity'),
                'revenue' => (float) $group->sum('total_idr'),
            ])
            ->sortByDesc('qty')
            ->take(5)
            ->values();

        $topMenusChart = [
            'labels' => $topMenus->pluck('name')->all(),
            'quantities' => $topMenus->pluck('qty')->all(),
            'revenues' => $topMenus->pluck('revenue')->all(),
            'hasData' => $topMenus->isNotEmpty(),
            'summary' => $topMenus->isNotEmpty()
                ? "Menu terlaris 7 hari terakhir: {$topMenus->first()['name']} ({$topMenus->first()['qty']} porsi terjual)."
                : null,
        ];

        $latestRun = ForecastRun::query()
            ->where('status', 'completed')
            ->latest('run_at')
            ->first();

        $newSalesSinceLastForecast = $latestRun
            ? SalesTransaction::query()->where('sold_at', '>', $latestRun->run_at)->count()
            : SalesTransaction::query()->count();

        $nearRopIngredients = Ingredient::query()
            ->with('preferredSupplier')
            ->where('is_active', true)
            ->whereRaw('current_stock <= reorder_point * 1.15')
            ->orderByRaw('CASE WHEN reorder_point > 0 THEN current_stock / reorder_point ELSE 1 END ASC')
            ->get();

        // Chart 4: Critical stock vs reorder point (bullet chart, top 6)
        $criticalSlice = $nearRopIngredients->take(6);
        $criticalStockChart = [
            'labels' => $criticalSlice->pluck('name')->all(),
            'stockPct' => $criticalSlice->map(fn (Ingredient $ing): int => (float) $ing->reorder_point > 0
                ? (int) round(((float) $ing->current_stock / (float) $ing->reorder_point) * 100)
                : 100
            )->all(),
            'stocks' => $criticalSlice->map(fn (Ingredient $ing): float => (float) $ing->current_stock)->all(),
            'rops' => $criticalSlice->map(fn (Ingredient $ing): float => (float) $ing->reorder_point)->all(),
            'units' => $criticalSlice->pluck('unit')->all(),
            'hasData' => $criticalSlice->isNotEmpty(),
            'summary' => $criticalSlice->isNotEmpty()
                ? $criticalSlice->count().' bahan berada di bawah atau mendekati batas pesan ulang. Bahan paling kritis: '.$criticalSlice->first()->name.'.'
                : null,
        ];

        $todayReservations = Reservation::query()
            ->with('table')
            ->whereBetween('start_time', [$todayStart, $todayEnd])
            ->whereIn('status', [
                Reservation::STATUS_AWAITING_CONFIRMATION,
                Reservation::STATUS_CONFIRMED,
                Reservation::STATUS_PENDING_APPROVAL,
                Reservation::STATUS_ESCALATED,
                Reservation::STATUS_COMPLETED,
            ])
            ->orderBy('start_time')
            ->get();

        // Chart 5: Room occupancy today (doughnut)
        $totalTables = CafeTable::query()->where('status', '!=', 'maintenance')->count();
        $bookedTableCount = $todayReservations->pluck('table_id')->filter()->unique()->count();
        $availableTableCount = max(0, $totalTables - $bookedTableCount);
        $occupancyPct = $totalTables > 0 ? (int) round(($bookedTableCount / $totalTables) * 100) : 0;

        $occupancyChart = [
            'labels' => ['Terisi / Dibooking', 'Tersedia'],
            'values' => [$bookedTableCount, $availableTableCount],
            'colors' => ['#6B1D23', '#EFE7D8'],
            'hasData' => $totalTables > 0,
            'occupancyPct' => $occupancyPct,
            'summary' => $totalTables > 0
                ? "{$bookedTableCount} dari {$totalTables} ruang/meja ({$occupancyPct}%) memiliki jadwal hari ini."
                : null,
        ];

        $incomingOrders = SupplierOrder::query()
            ->with(['supplier', 'stockAlert.ingredient'])
            ->whereIn('status', [SupplierOrder::STATUS_SENT_BY_AI, SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER])
            ->orderBy('expected_delivery_date')
            ->limit(8)
            ->get();

        $activeAlertsCount = StockAlert::query()
            ->whereIn('status', [StockAlert::STATUS_NOTIFIED_OWNER, StockAlert::STATUS_PO_DISPATCHED])
            ->count();

        return view('manager.dashboard', [
            'todayRevenue' => $todayRevenue,
            'todaySalesCount' => $todaySalesCount,
            'yesterdayRevenue' => $yesterdayRevenue,
            'todayVsYesterdayPct' => $todayVsYesterdayPct,
            'latestRun' => $latestRun,
            'newSalesSinceLastForecast' => $newSalesSinceLastForecast,
            'nearRopIngredients' => $nearRopIngredients,
            'todayReservations' => $todayReservations,
            'incomingOrders' => $incomingOrders,
            'activeAlertsCount' => $activeAlertsCount,
            'revenue7dChart' => $revenue7dChart,
            'peakHoursChart' => $peakHoursChart,
            'topMenusChart' => $topMenusChart,
            'criticalStockChart' => $criticalStockChart,
            'occupancyChart' => $occupancyChart,
        ]);
    }
}
