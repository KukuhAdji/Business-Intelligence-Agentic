<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reservation\RejectReservationRequest;
use App\Models\CafeTable;
use App\Models\Reservation;
use App\Services\ReservationBookingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ManagerSpaceController extends Controller
{
    public function __construct(
        private readonly ReservationBookingService $bookingService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Reservation::class);

        $this->bookingService->purgeExpiredUnconfirmedBookings();

        $rawDate = trim((string) $request->query('date', ''));
        $date = '';
        $targetDate = null;
        if ($rawDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) === 1) {
            try {
                $targetDate = Carbon::createFromFormat('Y-m-d', $rawDate, config('app.timezone'));
                $date = $targetDate->toDateString();
            } catch (\Throwable) {
                $targetDate = null;
            }
        }

        $status = (string) $request->query('status', 'all');
        $area = (string) $request->query('area', 'all');

        $query = Reservation::query()->with('table')->orderBy('start_time');

        if ($targetDate !== null) {
            $query->whereBetween('start_time', [$targetDate->copy()->startOfDay(), $targetDate->copy()->endOfDay()]);
        }

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($area !== 'all') {
            $query->whereHas('table', fn ($q) => $q->where('area', $area));
        }

        $reservations = $query->get();

        $occupancyDay = $targetDate?->copy() ?? now(config('app.timezone'));
        $occupancyDateStr = $occupancyDay->toDateString();

        $tables = CafeTable::query()->orderBy('code')->get();
        $dayBookings = Reservation::query()
            ->whereIn('status', [
                Reservation::STATUS_AWAITING_CONFIRMATION,
                Reservation::STATUS_PENDING_APPROVAL,
                Reservation::STATUS_CONFIRMED,
                Reservation::STATUS_ESCALATED,
                Reservation::STATUS_COMPLETED,
            ])
            ->whereBetween('start_time', [$occupancyDay->copy()->startOfDay(), $occupancyDay->copy()->endOfDay()])
            ->get()
            ->groupBy('table_id');

        $hours = range(8, 22);
        $occupancyMatrix = [];
        foreach ($tables as $table) {
            $tableReservations = $dayBookings->get($table->id, collect());
            $slots = [];
            foreach ($hours as $h) {
                $slotStart = $occupancyDay->copy()->setTime($h, 0);
                $slotEnd = $slotStart->copy()->addHour();
                $matched = $tableReservations->first(
                    fn (Reservation $r): bool => $r->start_time->lt($slotEnd) && $r->end_time->gt($slotStart)
                );
                $slots[$h] = $matched;
            }
            $occupancyMatrix[$table->id] = $slots;
        }

        $statusCounts = Reservation::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'all' => (int) $statusCounts->sum(),
            'awaiting_confirmation' => (int) ($statusCounts[Reservation::STATUS_AWAITING_CONFIRMATION] ?? 0),
            'confirmed' => (int) ($statusCounts[Reservation::STATUS_CONFIRMED] ?? 0),
            'completed' => (int) ($statusCounts[Reservation::STATUS_COMPLETED] ?? 0),
            'cancelled' => (int) ($statusCounts[Reservation::STATUS_CANCELLED] ?? 0),
        ];

        return view('manager.spaces', [
            'reservations' => $reservations,
            'tables' => $tables,
            'hours' => $hours,
            'occupancyMatrix' => $occupancyMatrix,
            'occupancyDateStr' => $occupancyDateStr,
            'dateFilter' => $date,
            'statusFilter' => $status,
            'areaFilter' => $area,
            'counts' => $counts,
        ]);
    }

    public function confirm(Request $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('approve', $reservation);

        $updated = $this->bookingService->confirmReservation($reservation, $request->user());

        return back()->with('success', "Booking {$updated->booking_code} ({$updated->customer_name}) berhasil dikonfirmasi.");
    }

    public function checkIn(Request $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('approve', $reservation);

        $updated = $this->bookingService->checkInReservation($reservation, $request->user());

        return back()->with('success', "Kehadiran tamu {$updated->customer_name} ({$updated->booking_code}) berhasil dicatat check-in.");
    }

    public function reject(RejectReservationRequest $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('reject', $reservation);

        $updated = $this->bookingService->rejectReservation(
            reservation: $reservation,
            actor: $request->user(),
            reason: (string) $request->validated('rejection_reason'),
        );

        return back()->with('success', "Booking {$updated->booking_code} dibatalkan dan alasan telah dicatat.");
    }

    public function escalate(Request $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('escalate', $reservation);

        $updated = $this->bookingService->escalateReservation(
            reservation: $reservation,
            actor: $request->user(),
            note: $request->input('note'),
        );

        return back()->with('success', "Booking {$updated->booking_code} ditandai sebagai eskalasi khusus.");
    }
}
