<?php

namespace App\Http\Controllers;

use App\Contracts\AiServiceInterface;
use App\Http\Requests\Public\ReservationChatRequest;
use App\Http\Requests\Public\StorePartnershipInquiryRequest;
use App\Models\CafeTable;
use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class PublicPortalController extends Controller
{
    public function __construct(
        private readonly PartnershipTriageService $partnershipService,
        private readonly ReservationBookingService $reservationService,
        private readonly AiServiceInterface $aiService,
    ) {}

    public function index(): View
    {
        // Least privilege: landing page performs zero queries to internal BI, stock, supplier, or revenue tables.
        return view('portal.index');
    }

    public function showPartnershipForm(): View
    {
        return view('portal.kemitraan');
    }

    public function storePartnershipInquiry(StorePartnershipInquiryRequest $request): RedirectResponse
    {
        $result = $this->partnershipService->submitPublicInquiry(
            validated: $request->validated(),
            proposalFile: $request->file('proposal_file'),
        );

        $inquiry = $result['inquiry'];

        return redirect()
            ->route('portal.kemitraan')
            ->with('partnership_ticket', [
                'inquiry_code' => $inquiry->inquiry_code,
                'organization_name' => $inquiry->organization_name,
                'event_title' => $inquiry->event_title,
                'requested_date' => $inquiry->requested_date?->translatedFormat('d M Y'),
                'guests_estimate' => $inquiry->guests_estimate,
                'status' => $inquiry->status,
                'fit_score' => $inquiry->fit_score,
                'ai_connected' => $result['ai_connected'],
                'response_time_ms' => $result['response_time_ms'],
            ]);
    }

    public function showReservationChat(Request $request): View
    {
        if (! $request->session()->has('reservation_chat_session_id')) {
            $request->session()->put('reservation_chat_session_id', 'rsv-sess-'.Str::random(16));
        }

        // Only expose public table capacity & area metadata (no customer/internal BI data)
        $tables = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->orderBy('capacity')
            ->get(['id', 'code', 'name', 'capacity', 'area']);

        return view('portal.reservasi', [
            'tables' => $tables,
            'chatSessionId' => (string) $request->session()->get('reservation_chat_session_id'),
        ]);
    }

    public function chatReservation(ReservationChatRequest $request): JsonResponse
    {
        $sessionId = (string) $request->session()->get('reservation_chat_session_id', 'rsv-sess-'.Str::random(12));
        $request->session()->put('reservation_chat_session_id', $sessionId);

        $validated = $request->validated();
        $message = $this->sanitize($validated['message']);
        $action = (string) ($validated['action'] ?? 'chat');

        // Parse structured + conversational hints
        $partySize = isset($validated['party_size'])
            ? (int) $validated['party_size']
            : $this->extractPartySize($message);
        $isVip = isset($validated['is_vip'])
            ? (bool) $validated['is_vip']
            : (bool) preg_match('/\bvip\b/i', $message);
        $date = $validated['date'] ?? $this->extractDate($message);
        $time = $validated['time'] ?? $this->extractTime($message);
        $durationHours = (int) ($validated['duration_hours'] ?? 2);
        $preferredArea = $validated['preferred_area'] ?? $this->extractArea($message);
        $customerName = isset($validated['customer_name']) ? $this->sanitize($validated['customer_name']) : null;
        $contact = isset($validated['contact']) ? $this->sanitize($validated['contact']) : null;
        $notes = isset($validated['notes']) ? $this->sanitize($validated['notes']) : null;

        // Call AI service with graceful fallback
        $aiConnected = false;
        $aiReply = null;
        try {
            $aiResponse = $this->aiService->handleReservationChatTurn($sessionId, $message, [
                'party_size' => $partySize ?? 2,
                'is_vip' => $isVip,
                'date' => $date,
                'time' => $time,
                'preferred_area' => $preferredArea,
            ]);
            $aiConnected = (bool) ($aiResponse['ai_connected'] ?? false);
            $aiReply = $aiResponse['reply_text'] ?? null;
        } catch (Throwable) {
            $aiConnected = false;
        }

        // If user hasn't specified date/time/party_size yet, guide them conversationally
        if ($partySize === null || $date === null || $time === null) {
            $missing = [];
            if ($partySize === null) {
                $missing[] = 'jumlah tamu';
            }
            if ($date === null) {
                $missing[] = 'tanggal kunjungan';
            }
            if ($time === null) {
                $missing[] = 'jam kedatangan (08:00–21:00)';
            }

            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => 'Halo! Saya Asisten Reservasi BRISE Coffee Shop Jember. Untuk mengecek ketersediaan meja, mohon lengkapi: '.implode(', ', $missing).'.',
                'parsed_slots' => [
                    'party_size' => $partySize,
                    'date' => $date,
                    'time' => $time,
                    'is_vip' => $isVip,
                    'preferred_area' => $preferredArea,
                ],
                'availability' => [],
                'alternatives' => [],
                'booking' => null,
            ]);
        }

        $startTime = Carbon::parse("{$date} {$time}", config('app.timezone'));
        $endTime = $startTime->copy()->addHours($durationHours);

        if ($startTime->isPast()) {
            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => 'Waktu yang dipilih sudah lewat. Silakan pilih tanggal dan jam mendatang (08:00–21:00 WIB).',
                'parsed_slots' => [
                    'party_size' => $partySize,
                    'date' => $date,
                    'time' => $time,
                    'is_vip' => $isVip,
                    'preferred_area' => $preferredArea,
                ],
                'availability' => [],
                'alternatives' => [],
                'booking' => null,
            ]);
        }

        // Check live availability
        $availableTables = $this->reservationService->findAvailableTables($startTime, $endTime, $partySize, $preferredArea);
        $routing = $this->reservationService->determineRouting($partySize, $isVip);

        // Execute booking if action=book and customer contact info is provided
        if ($action === 'book' && filled($customerName) && filled($contact)) {
            $bookingResult = $this->reservationService->createBooking([
                'customer_name' => $customerName,
                'contact' => $contact,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'party_size' => $partySize,
                'is_vip' => $isVip,
                'table_id' => $validated['table_id'] ?? null,
                'preferred_area' => $preferredArea,
                'notes' => $notes,
            ]);

            if (! $bookingResult['success']) {
                return response()->json([
                    'ai_connected' => $aiConnected,
                    'reply_text' => $bookingResult['message'],
                    'parsed_slots' => [
                        'party_size' => $partySize,
                        'date' => $date,
                        'time' => $time,
                        'is_vip' => $isVip,
                        'preferred_area' => $preferredArea,
                    ],
                    'availability' => [],
                    'alternatives' => $bookingResult['alternatives'],
                    'booking' => null,
                ]);
            }

            $res = $bookingResult['reservation'];

            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => $bookingResult['message'],
                'parsed_slots' => [
                    'party_size' => $partySize,
                    'date' => $date,
                    'time' => $time,
                    'is_vip' => $isVip,
                    'preferred_area' => $preferredArea,
                ],
                'availability' => [],
                'alternatives' => [],
                'booking' => [
                    'booking_code' => $res->booking_code,
                    'status' => $res->status,
                    'tier' => $res->tier,
                    'is_vip' => $res->is_vip,
                    'party_size' => $res->party_size,
                    'table_code' => $res->table?->code,
                    'table_name' => $res->table?->name,
                    'start_time' => $res->start_time->translatedFormat('d M Y, H:i'),
                    'end_time' => $res->end_time->format('H:i'),
                    'rule_label' => $bookingResult['routing']['rule_label'],
                ],
            ]);
        }

        // Availability check response (before final confirm)
        if ($availableTables->isEmpty() && $routing['auto_lock']) {
            $alternatives = $this->reservationService->suggestAlternativeSlots($startTime, $durationHours * 60, $partySize, $preferredArea);

            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => "Maaf, seluruh meja untuk {$partySize} orang pada ".$startTime->translatedFormat('d M Y, H:i').' WIB sudah terisi. Berikut slot alternatif yang masih kosong:',
                'parsed_slots' => [
                    'party_size' => $partySize,
                    'date' => $date,
                    'time' => $time,
                    'is_vip' => $isVip,
                    'preferred_area' => $preferredArea,
                ],
                'availability' => [],
                'alternatives' => $alternatives,
                'booking' => null,
            ]);
        }

        $tableSummary = $availableTables->take(3)->map(fn (CafeTable $t): array => [
            'id' => $t->id,
            'code' => $t->code,
            'name' => $t->name,
            'capacity' => $t->capacity,
            'area' => $t->area,
        ])->values()->all();

        $availabilityMsg = $routing['auto_lock']
            ? "Meja tersedia untuk {$partySize} orang pada ".$startTime->translatedFormat('d M Y, H:i')."–{$endTime->format('H:i')} WIB ({$routing['rule_label']}). Silakan isi Nama & No. HP lalu klik Konfirmasi Reservasi."
            : ($aiReply ?? "Permintaan untuk {$partySize} orang".($isVip ? ' (VIP)' : '')." akan diteruskan sebagai Eskalasi ke Store Manager ({$routing['rule_label']}). Silakan isi Nama & No. HP untuk meneruskan permintaan.");

        return response()->json([
            'ai_connected' => $aiConnected,
            'reply_text' => $availabilityMsg,
            'parsed_slots' => [
                'party_size' => $partySize,
                'date' => $date,
                'time' => $time,
                'is_vip' => $isVip,
                'preferred_area' => $preferredArea,
            ],
            'availability' => $tableSummary,
            'alternatives' => [],
            'booking' => null,
        ]);
    }

    private function sanitize(?string $text): string
    {
        return trim(strip_tags((string) $text));
    }

    private function extractPartySize(string $message): ?int
    {
        if (preg_match('/(\d{1,3})\s*(?:orang|org|pax|tamu|peserta)/i', $message, $m)) {
            return max(1, min(100, (int) $m[1]));
        }

        return null;
    }

    private function extractDate(string $message): ?string
    {
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $message, $m)) {
            return $m[1];
        }
        if (preg_match('/\bbesok\b/i', $message)) {
            return now()->addDay()->toDateString();
        }
        if (preg_match('/\bhari ini\b/i', $message)) {
            return now()->toDateString();
        }

        return null;
    }

    private function extractTime(string $message): ?string
    {
        if (preg_match('/\b([01]?\d|2[0-3])[:.]([0-5]\d)\b/', $message, $m)) {
            return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
        }

        return null;
    }

    private function extractArea(string $message): ?string
    {
        if (preg_match('/\bmeeting|vip|rapat|corner\b/i', $message)) {
            return 'meeting_corner';
        }
        if (preg_match('/\boutdoor|teras|taman|luar\b/i', $message)) {
            return 'outdoor';
        }
        if (preg_match('/\bindoor|dalam|ac\b/i', $message)) {
            return 'indoor';
        }

        return null;
    }
}
