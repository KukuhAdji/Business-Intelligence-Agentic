<?php

namespace App\Http\Controllers;

use App\Contracts\AiServiceInterface;
use App\Http\Requests\Public\ReservationChatRequest;
use App\Http\Requests\Public\StorePartnershipInquiryRequest;
use App\Models\CafeTable;
use App\Models\MenuItem;
use App\Models\PartnershipInquiry;
use App\Models\Reservation;
use App\Models\UserMenuPreference;
use App\Services\PartnershipTriageService;
use App\Services\ReservationBookingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class CustomerPortalController extends Controller
{
    public function __construct(
        private readonly PartnershipTriageService $partnershipService,
        private readonly ReservationBookingService $reservationService,
        private readonly AiServiceInterface $aiService,
    ) {}

    public function home(): View
    {
        // Only public catalog columns are read; internal COGS, margin, and supplier fields are excluded.
        $menus = MenuItem::query()
            ->where('is_available', true)
            ->orderByDesc('is_featured')
            ->orderBy('display_category')
            ->orderBy('name')
            ->get([
                'id',
                'sku',
                'name',
                'slug',
                'category',
                'display_category',
                'category_slug',
                'price_idr',
                'description',
                'taste_tags',
                'dietary_tags',
                'image_path',
                'is_featured',
                'promo_bundle_meta',
            ]);

        $highlights = $menus
            ->map(function (MenuItem $item): array {
                return [
                    'id' => $item->id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'slug' => $item->slug ?: Str::slug($item->name),
                    'category' => $item->display_category ?: ucfirst($item->category),
                    'category_slug' => $item->category_slug ?: Str::slug($item->category),
                    'price_idr' => $item->price_idr,
                    'price' => 'Rp '.number_format($item->price_idr, 0, ',', '.'),
                    'description' => $item->description,
                    'taste_tags' => is_array($item->taste_tags) ? $item->taste_tags : [],
                    'dietary_tags' => is_array($item->dietary_tags) ? $item->dietary_tags : [],
                    'is_featured' => (bool) $item->is_featured,
                    'url' => $item->imageUrl(),
                ];
            })
            ->filter(fn (array $item): bool => filled($item['url']))
            ->values();

        $catalog = $menus
            ->groupBy(fn (MenuItem $m): string => $m->display_category ?: ucfirst($m->category))
            ->map(fn ($group, $catName): array => [
                'category' => $catName,
                'category_slug' => Str::slug((string) $catName),
                'items' => $group->map(fn (MenuItem $m): array => [
                    'sku' => $m->sku,
                    'name' => $m->name,
                    'price' => 'Rp '.number_format($m->price_idr, 0, ',', '.'),
                    'price_idr' => $m->price_idr,
                ])->values()->all(),
            ])
            ->values();

        return view('customer.home', [
            'highlights' => $highlights,
            'catalog' => $catalog,
        ]);
    }

    public function showMenuAi(Request $request): View
    {
        if (! $request->session()->has('menu_ai_session_id')) {
            $request->session()->put('menu_ai_session_id', 'menu-ai-'.Str::random(14));
        }

        $featuredMenus = MenuItem::query()
            ->where('is_available', true)
            ->orderByDesc('is_featured')
            ->orderBy('price_idr')
            ->limit(8)
            ->get(['id', 'sku', 'name', 'display_category', 'price_idr', 'description', 'taste_tags', 'dietary_tags', 'image_path']);

        return view('customer.menu-ai', [
            'initialQuery' => trim((string) $request->query('q', '')),
            'sessionId' => (string) $request->session()->get('menu_ai_session_id'),
            'featuredMenus' => $featuredMenus,
        ]);
    }

    public function recommendMenuAi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:3', 'max:600'],
            'max_budget_idr' => ['nullable', 'integer', 'min:5000', 'max:500000'],
        ]);

        $sessionId = (string) $request->session()->get('menu_ai_session_id', 'menu-ai-'.Str::random(14));
        $request->session()->put('menu_ai_session_id', $sessionId);

        $prompt = trim(strip_tags((string) $validated['prompt']));
        $maxBudget = isset($validated['max_budget_idr']) ? (int) $validated['max_budget_idr'] : null;

        $aiResponse = $this->aiService->recommendMenu($sessionId, $prompt, [
            'user_id' => Auth::id(),
            'max_budget_idr' => $maxBudget,
        ]);

        $aiConnected = (bool) ($aiResponse['ai_connected'] ?? false);
        $recommendations = is_array($aiResponse['recommendations'] ?? null) ? $aiResponse['recommendations'] : [];
        $toolSteps = is_array($aiResponse['tool_steps'] ?? null) ? $aiResponse['tool_steps'] : [];

        // Graceful DB-backed fallback if FastAPI is offline or returned empty matches.
        if (! $aiConnected || $recommendations === []) {
            $fallback = $this->curateMenusFromDatabase($prompt, $maxBudget);
            $recommendations = $fallback['recommendations'];
            $extracted = $fallback['extracted_preferences'];
            $replyText = $aiConnected
                ? (string) ($aiResponse['reply_text'] ?? $fallback['reply_text'])
                : $fallback['reply_text'];
            if ($toolSteps === []) {
                $toolSteps = $fallback['tool_steps'];
            }
        } else {
            $extracted = is_array($aiResponse['extracted_preferences'] ?? null) ? $aiResponse['extracted_preferences'] : [];
            $replyText = (string) ($aiResponse['reply_text'] ?? 'Berikut rekomendasi menu BRISE yang sesuai dengan referensi Anda.');
        }

        // Enrich image URLs safely from local/public assets.
        $menuLookup = MenuItem::query()
            ->whereIn('sku', collect($recommendations)->pluck('sku')->filter()->all())
            ->get()
            ->keyBy('sku');

        $enriched = collect($recommendations)->map(function (array $rec) use ($menuLookup): array {
            $item = $menuLookup->get((string) ($rec['sku'] ?? ''));

            return [
                'id' => $item?->id ?? ($rec['id'] ?? null),
                'sku' => (string) ($rec['sku'] ?? $item?->sku ?? ''),
                'name' => (string) ($rec['name'] ?? $item?->name ?? ''),
                'category' => (string) ($rec['category'] ?? $item?->display_category ?? 'Menu BRISE'),
                'price_idr' => (int) ($rec['price_idr'] ?? $item?->price_idr ?? 0),
                'description' => (string) ($rec['description'] ?? $item?->description ?? ''),
                'match_reason' => (string) ($rec['match_reason'] ?? 'Sesuai preferensi rasa dan ketersediaan stok aktif hari ini.'),
                'match_score' => (int) ($rec['match_score'] ?? 90),
                'taste_tags' => is_array($rec['taste_tags'] ?? null) ? $rec['taste_tags'] : ($item?->taste_tags ?? []),
                'dietary_tags' => is_array($rec['dietary_tags'] ?? null) ? $rec['dietary_tags'] : ($item?->dietary_tags ?? []),
                'image_url' => $item?->imageUrl() ?: ($rec['image_url'] ?? null),
            ];
        })->values()->all();

        UserMenuPreference::create([
            'user_id' => Auth::id(),
            'session_id' => $sessionId,
            'prompt_text' => $prompt,
            'extracted_preferences' => $extracted,
            'recommended_menu_ids' => collect($enriched)->pluck('id')->filter()->values()->all(),
            'ai_summary' => $replyText,
        ]);

        return response()->json([
            'ai_connected' => $aiConnected,
            'reply_text' => $replyText,
            'extracted_preferences' => $extracted,
            'tool_steps' => $toolSteps,
            'recommendations' => $enriched,
            'estimated_total_idr' => collect($enriched)->take(2)->sum('price_idr'),
        ]);
    }

    public function showBooking(Request $request): View
    {
        if (! $request->session()->has('reservation_chat_session_id')) {
            $request->session()->put('reservation_chat_session_id', 'rsv-sess-'.Str::random(16));
        }

        $tables = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->orderBy('capacity')
            ->get(['id', 'code', 'name', 'capacity', 'area', 'notes']);

        $preselectedSkus = array_values(array_filter(explode(',', (string) $request->query('menus', ''))));
        $preselectedMenus = $preselectedSkus !== []
            ? MenuItem::query()
                ->whereIn('sku', $preselectedSkus)
                ->where('is_available', true)
                ->get(['id', 'sku', 'name', 'price_idr', 'display_category'])
                ->map(fn (MenuItem $m): array => [
                    'sku' => $m->sku,
                    'name' => $m->name,
                    'price_idr' => $m->price_idr,
                    'qty' => 1,
                ])
                ->values()
                ->all()
            : [];

        return view('customer.booking', [
            'tables' => $tables,
            'preselectedMenus' => $preselectedMenus,
            'chatSessionId' => (string) $request->session()->get('reservation_chat_session_id'),
        ]);
    }

    public function chatBooking(ReservationChatRequest $request): JsonResponse
    {
        $sessionId = (string) $request->session()->get('reservation_chat_session_id', 'rsv-sess-'.Str::random(12));
        $request->session()->put('reservation_chat_session_id', $sessionId);

        $validated = $request->validated();
        $message = $this->sanitize($validated['message']);
        $action = (string) ($validated['action'] ?? 'chat');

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
        $customerEmail = isset($validated['customer_email']) ? strtolower(trim((string) $validated['customer_email'])) : null;
        $contact = isset($validated['contact']) ? $this->sanitize($validated['contact']) : $customerEmail;
        $notes = isset($validated['notes']) ? $this->sanitize($validated['notes']) : null;
        $preselectedMenus = is_array($validated['preselected_menus'] ?? null) ? $validated['preselected_menus'] : null;

        $aiConnected = false;
        $aiReply = null;
        try {
            $aiResponse = $this->aiService->handleBookingChat($sessionId, $message, [
                'party_size' => $partySize ?? 2,
                'is_vip' => $isVip,
                'date' => $date,
                'time' => $time,
                'duration_hours' => $durationHours,
                'preferred_area' => $preferredArea,
            ]);
            $aiConnected = (bool) ($aiResponse['ai_connected'] ?? false);
            $aiReply = $aiResponse['reply_text'] ?? null;
        } catch (Throwable) {
            $aiConnected = false;
        }

        if ($partySize === null || $date === null || $time === null) {
            $missing = [];
            if ($partySize === null) {
                $missing[] = 'jumlah tamu';
            }
            if ($date === null) {
                $missing[] = 'tanggal kunjungan';
            }
            if ($time === null) {
                $missing[] = 'jam kedatangan (08:00-21:00 WIB)';
            }

            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => 'Untuk mengecek ketersediaan ruang di BRISE Coffee & Eatery Jember, sebutkan: '.implode(', ', $missing).'.',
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

        try {
            $startTime = Carbon::parse("{$date} {$time}", config('app.timezone'));
        } catch (Throwable) {
            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => 'Format tanggal atau jam kunjungan tidak valid. Gunakan format YYYY-MM-DD dan HH:MM (08:00-21:00 WIB).',
                'parsed_slots' => [
                    'party_size' => $partySize,
                    'date' => null,
                    'time' => null,
                    'is_vip' => $isVip,
                    'preferred_area' => $preferredArea,
                ],
                'availability' => [],
                'alternatives' => [],
                'booking' => null,
            ]);
        }

        $endTime = $startTime->copy()->addHours($durationHours);

        if ($startTime->isPast()) {
            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => 'Waktu yang dipilih sudah berlalu. Pilih tanggal dan jam mendatang (08:00-21:00 WIB).',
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

        $outsideOperatingHours = $startTime->hour < 8
            || ! $endTime->isSameDay($startTime)
            || $endTime->hour > 22
            || ($endTime->hour === 22 && $endTime->minute > 0);

        if ($outsideOperatingHours) {
            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => 'Jam pemesanan ruang BRISE tersedia pukul 08:00-22:00 WIB (jadwal selesai maksimal 22:00 WIB). Silakan sesuaikan jam datang atau durasi kunjungan.',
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

        $effectiveArea = $preferredArea ?: ($isVip ? 'meeting_corner' : null);
        $availableTables = $this->reservationService->findAvailableTables($startTime, $endTime, $partySize, $effectiveArea);
        $routing = $this->reservationService->determineRouting($partySize, $isVip);

        if ($action === 'book' && filled($customerName) && filled($customerEmail)) {
            $bookingResult = $this->reservationService->createBooking([
                'customer_name' => (string) $customerName,
                'customer_email' => (string) $customerEmail,
                'contact' => (string) ($contact ?: $customerEmail),
                'start_time' => $startTime,
                'end_time' => $endTime,
                'party_size' => $partySize,
                'is_vip' => $isVip,
                'table_id' => $validated['table_id'] ?? null,
                'preferred_area' => $effectiveArea,
                'notes' => $notes,
                'preselected_menus' => $preselectedMenus,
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
                    'customer_email' => $res->customer_email,
                    'email_sent' => (bool) ($bookingResult['email_sent'] ?? false),
                    'confirmation_expires_at' => $res->confirmation_expires_at
                        ?->timezone(config('app.timezone', 'Asia/Jakarta'))
                        ->translatedFormat('d M Y, H:i').' WIB',
                    'table_code' => $res->table?->code,
                    'table_name' => $res->table?->name,
                    'start_time' => $res->start_time->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i'),
                    'end_time' => $res->end_time->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i'),
                    'rule_label' => $bookingResult['routing']['rule_label'],
                    'preselected_menus' => $res->preselected_menus ?? [],
                ],
            ]);
        }

        if ($availableTables->isEmpty()) {
            $alternatives = $this->reservationService->suggestAlternativeSlots($startTime, $durationHours * 60, $partySize, $effectiveArea);

            return response()->json([
                'ai_connected' => $aiConnected,
                'reply_text' => "Slot meja untuk {$partySize} orang pada ".$startTime->translatedFormat('d M Y, H:i').' WIB sedang penuh atau melebihi kapasitas ruangan tersedia. Berikut jadwal alternatif yang masih tersedia:',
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

        $tableSummary = $availableTables->take(4)->map(fn (CafeTable $t): array => [
            'id' => $t->id,
            'code' => $t->code,
            'name' => $t->name,
            'capacity' => $t->capacity,
            'area' => $t->area,
        ])->values()->all();

        $availabilityMsg = $aiReply ?: ("Ruangan tersedia untuk {$partySize} orang pada ".$startTime->translatedFormat('d M Y, H:i')." sampai {$endTime->format('H:i')} WIB. Lengkapi nama pemesan dan email aktif di panel kanan lalu klik Kunci Jadwal Ruangan; kode booking dan tombol konfirmasi 10 menit akan dikirim langsung ke email Anda.");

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

    public function showPartnership(Request $request): View
    {
        if (! $request->session()->has('partnership_chat_session_id')) {
            $request->session()->put('partnership_chat_session_id', 'prt-sess-'.Str::random(14));
        }

        return view('customer.partnership', [
            'chatSessionId' => (string) $request->session()->get('partnership_chat_session_id'),
            'partnershipTypes' => PartnershipInquiry::PARTNERSHIP_TYPES,
        ]);
    }

    public function chatPartnership(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:1000'],
            'event_type' => ['nullable', 'string', 'max:64'],
            'requested_date' => ['nullable', 'date'],
            'guests_estimate' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $sessionId = (string) $request->session()->get('partnership_chat_session_id', 'prt-sess-'.Str::random(14));
        $message = $this->sanitize($validated['message']);

        $response = $this->aiService->handlePartnershipChat($sessionId, $message, [
            'event_type' => $validated['event_type'] ?? null,
            'requested_date' => $validated['requested_date'] ?? $this->extractDate($message),
            'guests_estimate' => $validated['guests_estimate'] ?? $this->extractPartySize($message),
        ]);

        return response()->json([
            'ai_connected' => (bool) ($response['ai_connected'] ?? false),
            'reply_text' => (string) ($response['reply_text'] ?? 'Silakan pilih kategori kerja sama bisnis (Sponsorship, Mitra Supplier, Investor, atau Open Tenant) dan lengkapi formulir proposal di panel kanan.'),
            'extracted_params' => is_array($response['extracted_params'] ?? null) ? $response['extracted_params'] : [],
        ]);
    }

    public function storePartnership(StorePartnershipInquiryRequest $request): RedirectResponse
    {
        $result = $this->partnershipService->submitPublicInquiry(
            validated: $request->validated(),
            proposalFile: $request->file('proposal_file'),
            userId: null,
        );

        $inquiry = $result['inquiry'];

        return redirect()
            ->route('customer.partnership')
            ->with('partnership_ticket', [
                'inquiry_code' => $inquiry->inquiry_code,
                'organization_name' => $inquiry->organization_name,
                'contact_email' => $inquiry->contact_email,
                'event_title' => $inquiry->event_title,
                'event_type' => $inquiry->event_type,
                'partnership_type_label' => $inquiry->partnershipTypeLabel(),
                'partnership_duration' => $inquiry->businessParam('partnership_duration'),
                'budget_idr' => $inquiry->budget_idr,
                'budget_label' => $inquiry->budgetLabel(),
                'requested_date' => $inquiry->requested_date?->translatedFormat('d M Y'),
                'guests_estimate' => $inquiry->guests_estimate,
                'status' => $inquiry->status,
                'fit_score' => $inquiry->fit_score,
                'ai_connected' => $result['ai_connected'],
                'response_time_ms' => $result['response_time_ms'],
            ]);
    }

    /**
     * Deterministic stock-verified database curation when FastAPI is unreachable.
     *
     * @return array<string, mixed>
     */
    private function curateMenusFromDatabase(string $prompt, ?int $maxBudget): array
    {
        $lower = mb_strtolower($prompt);
        $detectedBudget = $maxBudget;
        if ($detectedBudget === null && preg_match('/(\d{2,3})\s*(?:rb|ribu|k)\b/i', $lower, $m)) {
            $detectedBudget = ((int) $m[1]) * 1000;
        } elseif ($detectedBudget === null && preg_match('/rp\.?\s*(\d{2,3})[.,](\d{3})/i', $lower, $m)) {
            $detectedBudget = (int) ($m[1].$m[2]);
        }

        $wantsNonCoffee = (bool) preg_match('/non[- ]?kopi|tanpa kopi|bukan kopi|non coffee|teh|jus|matcha|cokelat/i', $lower);
        $wantsDairyFree = (bool) preg_match('/oat|alergi susu|tanpa susu sapi|dairy[- ]?free|ramah lambung|lactose/i', $lower);
        $wantsFresh = (bool) preg_match('/segar|dingin|panas|buah|buah-buahan|citrus|siang/i', $lower);
        $wantsCreamy = (bool) preg_match('/creamy|lembut|manis|latte|milk/i', $lower);
        $wantsSnack = (bool) preg_match('/camilan|snack|pastry|croissant|donat|cake|makan|lapar|nugas/i', $lower);

        $candidates = MenuItem::query()
            ->with('recipeBoms.ingredient')
            ->where('is_available', true)
            ->get()
            ->filter(function (MenuItem $menu): bool {
                foreach ($menu->recipeBoms as $bom) {
                    if ($bom->ingredient && (float) $bom->ingredient->current_stock < (float) $bom->quantity_required) {
                        return false;
                    }
                }

                return true;
            });

        $scored = $candidates->map(function (MenuItem $menu) use ($wantsNonCoffee, $wantsDairyFree, $wantsFresh, $wantsCreamy, $wantsSnack, $detectedBudget): array {
            $score = 60;
            $reasons = [];
            $taste = array_map('strtolower', is_array($menu->taste_tags) ? $menu->taste_tags : []);
            $diet = array_map('strtolower', is_array($menu->dietary_tags) ? $menu->dietary_tags : []);

            if ($wantsDairyFree) {
                if (in_array('oat_milk', $diet, true) || in_array('dairy_free', $diet, true) || in_array('stomach_friendly', $diet, true)) {
                    $score += 24;
                    $reasons[] = 'Bebas susu sapi / ramah lambung';
                } elseif (in_array('dairy', $diet, true)) {
                    $score -= 30;
                }
            }

            if ($wantsNonCoffee) {
                if (in_array('non_coffee', $diet, true)) {
                    $score += 22;
                    $reasons[] = 'Pilihan non-kopi';
                } elseif ($menu->category === 'coffee') {
                    $score -= 25;
                }
            }

            if ($wantsFresh && array_intersect($taste, ['refreshing', 'fresh', 'fruity', 'citrus'])) {
                $score += 18;
                $reasons[] = 'Profil rasa segar';
            }

            if ($wantsCreamy && array_intersect($taste, ['creamy', 'smooth', 'sweet'])) {
                $score += 15;
                $reasons[] = 'Tekstur creamy lembut';
            }

            if ($wantsSnack && in_array($menu->category, ['pastry', 'food'], true)) {
                $score += 18;
                $reasons[] = 'Pas sebagai pendamping camilan';
            }

            if ($detectedBudget !== null) {
                if ($menu->price_idr <= $detectedBudget) {
                    $score += 12;
                    $reasons[] = 'Masuk anggaran <= Rp '.number_format($detectedBudget, 0, ',', '.');
                } else {
                    $score -= 35;
                }
            }

            if ($menu->is_featured) {
                $score += 6;
            }

            return [
                'id' => $menu->id,
                'sku' => $menu->sku,
                'name' => $menu->name,
                'category' => $menu->display_category ?: ucfirst($menu->category),
                'price_idr' => $menu->price_idr,
                'description' => $menu->description,
                'match_score' => min(99, max(45, $score)),
                'match_reason' => $reasons !== [] ? implode(' · ', array_unique($reasons)) : 'Stok bahan aktif dan populer di BRISE Jember',
                'taste_tags' => $menu->taste_tags ?? [],
                'dietary_tags' => $menu->dietary_tags ?? [],
                'image_url' => $menu->imageUrl(),
            ];
        })->sortByDesc('match_score')->take(4)->values()->all();

        return [
            'extracted_preferences' => array_filter([
                'max_budget_idr' => $detectedBudget,
                'non_coffee' => $wantsNonCoffee ?: null,
                'dairy_free_or_gentle' => $wantsDairyFree ?: null,
                'fresh' => $wantsFresh ?: null,
                'creamy' => $wantsCreamy ?: null,
                'with_snack' => $wantsSnack ?: null,
            ]),
            'recommendations' => $scored,
            'tool_steps' => [
                'Memeriksa katalog menu_items aktif dan kecukupan stok recipe_bom di Supabase PostgreSQL',
                'Mencocokkan tag rasa, kebutuhan diet, dan batas anggaran pelanggan',
            ],
            'reply_text' => 'Berikut kurasi menu aktif BRISE yang stok bahannya tersedia hari ini dan paling cocok dengan referensi Anda. Anda dapat langsung menyertakannya ke sesi booking ruangan.',
        ];
    }

    private function sanitize(?string $text): string
    {
        return trim(strip_tags((string) $text));
    }

    private function extractPartySize(string $message): ?int
    {
        if (preg_match('/(\d{1,3})\s*(?:orang|org|pax|tamu|peserta)/i', $message, $m)) {
            return max(1, min(150, (int) $m[1]));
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
