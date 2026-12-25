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

        $date = (string) $request->query('date', '');
        $status = (string) $request->query('status', 'all');
        $area = (string) $request->query('area', 'all');

        $query = Reservation::query()->with('table')->orderBy('start_time');

        if ($date !== '') {
            $targetDate = Carbon::parse($date, config('app.timezone'));
            $query->whereBetween('start_time', [$targetDate->copy()->startOfDay(), $targetDate->copy()->endOfDay()]);
        }

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($area !== 'all') {
            $query->whereHas('table', fn ($q) => $q->where('area', $area));
        }

        $reservations = $query->get();

        $occupancyDateStr = $date !== '' ? $date : now()->toDateString();
        $occupancyDay = Carbon::parse($occupancyDateStr, config('app.timezone'));

        $tables = CafeTable::query()->orderBy('code')->get();
        $dayBookings = Reservation::query()
            ->whereIn('status', ['pending_approval', 'confirmed', 'escalated', 'completed'])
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

        $counts = [
            'all' => Reservation::count(),
            'pending_approval' => Reservation::where('status', 'pending_approval')->count(),
            'escalated' => Reservation::where('status', 'escalated')->count(),
            'confirmed' => Reservation::where('status', 'confirmed')->count(),
            'completed' => Reservation::where('status', 'completed')->count(),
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
