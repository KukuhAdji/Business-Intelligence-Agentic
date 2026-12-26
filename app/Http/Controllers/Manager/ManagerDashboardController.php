<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ForecastRun;
use App\Models\Ingredient;
use App\Models\Reservation;
use App\Models\SalesTransaction;
use App\Models\StockAlert;
use App\Models\SupplierOrder;
use App\Services\ReservationBookingService;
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

        $todayRevenue = (int) SalesTransaction::query()
            ->whereBetween('sold_at', [$todayStart, $todayEnd])
            ->sum('total_idr');

        $todaySalesCount = SalesTransaction::query()
            ->whereBetween('sold_at', [$todayStart, $todayEnd])
            ->count();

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
            'latestRun' => $latestRun,
            'newSalesSinceLastForecast' => $newSalesSinceLastForecast,
            'nearRopIngredients' => $nearRopIngredients,
            'todayReservations' => $todayReservations,
            'incomingOrders' => $incomingOrders,
            'activeAlertsCount' => $activeAlertsCount,
        ]);
    }
}
