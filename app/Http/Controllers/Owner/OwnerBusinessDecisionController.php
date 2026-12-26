<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Partnership\DecidePartnershipRequest;
use App\Models\BusinessRule;
use App\Models\CafeTable;
use App\Models\ForecastResult;
use App\Models\ForecastRun;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OwnerBusinessDecisionController extends Controller
{
    public function __construct(
        private readonly PartnershipTriageService $triageService,
        private readonly ReservationBookingService $bookingService,
    ) {}

    public function index(Request $request): View
    {
        $this->bookingService->purgeExpiredUnconfirmedBookings();
        $this->triageService->expireOverduePartnerships();

        $status = (string) $request->query('status', 'all');

        $query = PartnershipInquiry::query()->latest();
        if ($status === 'pending' || $status === 'pending_decision') {
            $query->whereIn('status', PartnershipInquiry::PENDING_OWNER_STATUSES);
        } elseif ($status === 'approved') {
            $query->whereIn('status', [
                PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION,
                PartnershipInquiry::STATUS_CONFIRMED,
                PartnershipInquiry::STATUS_APPROVED,
            ]);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }
        $inquiries = $query->get();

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
            ->whereIn('status', Reservation::ACTIVE_LOCK_STATUSES)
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
                $tone = $q50 >= ($avgDailyRevenue * 1.15) ? 'warning' : ($q50 <= ($avgDailyRevenue * 0.85) ? 'success' : 'neutral');
            } else {
                $level = $isWeekend ? 'Akhir Pekan (Ramai)' : 'Hari Kerja (Lega)';
                $tone = $isWeekend ? 'warning' : 'success';
            }

            $crowdProjections[$dateStr] = [
                'q50_revenue_idr' => $q50,
                'level' => $level,
                'tone' => $tone,
                'existing_reservations' => $reservationsByDate->get($dateStr, collect())->count(),
            ];
        }

        $tables = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->orderByDesc('capacity')
            ->get(['id', 'code', 'name', 'capacity', 'area']);

        $rules = BusinessRule::query()
            ->with('updater')
            ->orderBy('id')
            ->get();

        $counts = [
            'all' => PartnershipInquiry::count(),
            'pending' => PartnershipInquiry::whereIn('status', PartnershipInquiry::PENDING_OWNER_STATUSES)->count(),
            'awaiting_partner' => PartnershipInquiry::where('status', PartnershipInquiry::STATUS_APPROVED_AWAITING_CONFIRMATION)->count(),
            'confirmed' => PartnershipInquiry::whereIn('status', [PartnershipInquiry::STATUS_CONFIRMED, PartnershipInquiry::STATUS_APPROVED])->count(),
            'expired' => PartnershipInquiry::where('status', PartnershipInquiry::STATUS_EXPIRED)->count(),
            'rejected' => PartnershipInquiry::where('status', PartnershipInquiry::STATUS_REJECTED)->count(),
        ];

        return view('owner.business-decisions', [
            'inquiries' => $inquiries,
            'crowdProjections' => $crowdProjections,
            'tables' => $tables,
            'rules' => $rules,
            'statusFilter' => $status,
            'counts' => $counts,
        ]);
    }

    public function decidePartnership(DecidePartnershipRequest $request, PartnershipInquiry $partnershipInquiry): RedirectResponse
    {
        Gate::authorize('decideFinal', $partnershipInquiry);

        $validated = $request->validated();
        $decision = (string) $validated['decision'];

        $tableId = null;
        $startTime = null;
        $endTime = null;

        if ($decision === 'approve' && ! empty($validated['lock_room'])) {
            $dateStr = $partnershipInquiry->requested_date?->toDateString() ?? now()->addDay()->toDateString();
            $tableId = (int) $validated['table_id'];
            $startTime = Carbon::parse("{$dateStr} {$validated['start_hour']}", config('app.timezone'));
            $endTime = Carbon::parse("{$dateStr} {$validated['end_hour']}", config('app.timezone'));
        }

        $result = $this->triageService->decideFinal(
            inquiry: $partnershipInquiry,
            actor: $request->user(),
            decision: $decision,
            tableId: $tableId,
            startTime: $startTime,
            endTime: $endTime,
            rejectionReason: $validated['rejection_reason'] ?? null,
        );

        $updated = $result['inquiry'];

        if ($decision === 'reject') {
            return redirect()
                ->route('owner.decisions.index')
                ->with('success', "Kerja sama {$updated->inquiry_code} ditolak dan alasan telah dicatat ke memori agen.");
        }

        if ($result['email_sent']) {
            return redirect()
                ->route('owner.decisions.index')
                ->with('success', "Kerja sama {$updated->inquiry_code} disetujui. Email konfirmasi (batas 2x24 jam) berhasil dikirim ke {$updated->contact_email}.");
        }

        return redirect()
            ->route('owner.decisions.index')
            ->with('warning', "Kerja sama {$updated->inquiry_code} disetujui (batas konfirmasi 2x24 jam), namun pengiriman email SMTP ke {$updated->contact_email} gagal: ".($result['email_error'] ?? 'periksa konfigurasi SMTP.'));
    }

    public function updateRule(Request $request, BusinessRule $businessRule): RedirectResponse
    {
        Gate::authorize('update', $businessRule);

        $validated = $request->validate([
            'rule_value' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $currentValue = is_array($businessRule->value) ? $businessRule->value : [];
        $valueKey = match ($businessRule->key) {
            'plafon_po_idr', 'auto_restock_po_plafon_idr' => 'amount',
            'min_promo_margin_pct' => 'percentage',
            'max_auto_party_size' => 'guests',
            'default_lead_time_days' => 'days',
            'supplier_sla_hours' => 'hours',
            default => array_key_first($currentValue) ?? 'value',
        };

        $castedValue = $businessRule->value_type === 'decimal'
            ? round((float) $validated['rule_value'], 2)
            : (int) round((float) $validated['rule_value']);

        $businessRule->update([
            'value' => [$valueKey => $castedValue],
            'description' => $validated['description'] ?? $businessRule->description,
            'updated_by' => $request->user()?->id,
        ]);

        return redirect()
            ->route('owner.decisions.index')
            ->with('success', "Kebijakan guardrail '{$businessRule->label}' berhasil diperbarui.");
    }
}
