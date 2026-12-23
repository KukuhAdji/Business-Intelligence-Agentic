<?php

namespace App\Http\Controllers;

use App\Http\Requests\Partnership\DecidePartnershipRequest;
use App\Http\Requests\Partnership\SendClarificationRequest;
use App\Models\CafeTable;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Services\PartnershipTriageService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PartnershipController extends Controller
{
    public function __construct(
        private readonly PartnershipTriageService $triageService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', PartnershipInquiry::class);

        $status = (string) $request->query('status', 'all');

        $query = PartnershipInquiry::query()->latest();
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $inquiries = $query->get();

        // Crowd projection comparison from latest forecast run + reservations on requested dates
        $latestRun = ForecastRun::query()->latest('run_at')->first();
        $revenueForecasts = collect();
        $avgDailyRevenue = 3500000.0;

        if ($latestRun) {
            $revenueForecasts = ForecastResult::query()
                ->where('forecast_run_id', $latestRun->id)
                ->where('target_type', 'revenue')
                ->get()
                ->keyBy(fn (ForecastResult $r): string => $r->forecast_date->toDateString());

            if ($revenueForecasts->isNotEmpty()) {
                $avgDailyRevenue = (float) $revenueForecasts->avg('q50');
            }
        }

        $requestedDates = $inquiries
            ->pluck('requested_date')
            ->filter()
            ->map(fn ($d) => $d->toDateString())
            ->unique()
            ->values();

        $reservationsByDate = Reservation::query()
            ->whereIn('status', ['pending_approval', 'confirmed'])
            ->whereIn('start_time', function ($q) use ($requestedDates): void {
                $q->select('start_time')->from('reservations');
            })
            ->get()
            ->groupBy(fn (Reservation $r): string => $r->start_time->toDateString());

        $crowdProjections = [];
        foreach ($requestedDates as $dateStr) {
            $carbonDate = Carbon::parse($dateStr);
            $forecast = $revenueForecasts->get($dateStr);
            $q50 = $forecast ? (float) $forecast->q50 : null;
            $isWeekend = $carbonDate->isFriday() || $carbonDate->isSaturday() || $carbonDate->isSunday();

            if ($q50 !== null) {
                $level = $q50 >= ($avgDailyRevenue * 1.15) ? 'Tinggi (Ramai)' : ($q50 <= ($avgDailyRevenue * 0.85) ? 'Rendah (Lega)' : 'Normal');
                $badgeColor = $q50 >= ($avgDailyRevenue * 1.15) ? 'amber' : ($q50 <= ($avgDailyRevenue * 0.85) ? 'emerald' : 'stone');
            } else {
                $level = $isWeekend ? 'Perkiraan Akhir Pekan (Ramai)' : 'Perkiraan Hari Kerja (Lega)';
                $badgeColor = $isWeekend ? 'amber' : 'emerald';
            }

            $existingCount = $reservationsByDate->get($dateStr, collect())->count();

            $crowdProjections[$dateStr] = [
                'q50_revenue_idr' => $q50,
                'level' => $level,
                'badge_color' => $badgeColor,
                'existing_reservations' => $existingCount,
            ];
        }

        $tables = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->orderByDesc('capacity')
            ->get(['id', 'code', 'name', 'capacity', 'area']);

        $counts = [
            'all' => PartnershipInquiry::count(),
            'clarification_pending' => PartnershipInquiry::where('status', 'clarification_pending')->count(),
            'pending_decision' => PartnershipInquiry::where('status', 'pending_decision')->count(),
            'approved' => PartnershipInquiry::where('status', 'approved')->count(),
            'rejected' => PartnershipInquiry::where('status', 'rejected')->count(),
        ];

        return view('partnerships.index', [
            'inquiries' => $inquiries,
            'crowdProjections' => $crowdProjections,
            'tables' => $tables,
            'statusFilter' => $status,
            'counts' => $counts,
            'isOwner' => $request->user()->isOwner(),
        ]);
    }

    public function sendClarification(SendClarificationRequest $request, PartnershipInquiry $partnershipInquiry): RedirectResponse
    {
        Gate::authorize('sendClarification', $partnershipInquiry);

        $this->triageService->approveClarificationReply(
            inquiry: $partnershipInquiry,
            actor: $request->user(),
            replyMessage: (string) $request->validated('draft_reply'),
        );

        return redirect()
            ->route('partnerships.index')
            ->with('status', "Balasan klarifikasi untuk {$partnershipInquiry->inquiry_code} disetujui (Tingkat 2) dan diteruskan ke antrean keputusan final Owner.");
    }

    public function decide(DecidePartnershipRequest $request, PartnershipInquiry $partnershipInquiry): RedirectResponse
    {
        Gate::authorize('decideFinal', $partnershipInquiry);

        $validated = $request->validated();
        $decision = (string) $validated['decision'];

        $tableId = null;
        $startTime = null;
        $endTime = null;

        if ($decision === 'approve' && ! empty($validated['lock_room'])) {
            $dateStr = $partnershipInquiry->requested_date?->toDateString() ?? now()->addDays(1)->toDateString();
            $tableId = (int) $validated['table_id'];
            $startTime = Carbon::parse("{$dateStr} {$validated['start_hour']}", config('app.timezone'));
            $endTime = Carbon::parse("{$dateStr} {$validated['end_hour']}", config('app.timezone'));
        }

        $updated = $this->triageService->decideFinal(
            inquiry: $partnershipInquiry,
            actor: $request->user(),
            decision: $decision,
            tableId: $tableId,
            startTime: $startTime,
            endTime: $endTime,
            rejectionReason: $validated['rejection_reason'] ?? null,
        );

        $msg = $decision === 'approve'
            ? "Kemitraan {$updated->inquiry_code} resmi DISETUJUI (Tingkat 3)."
            : "Kemitraan {$updated->inquiry_code} ditolak dan alasan telah dicatat ke memori operasional AI.";

        return redirect()
            ->route('partnerships.index')
            ->with('status', $msg);
    }
}
