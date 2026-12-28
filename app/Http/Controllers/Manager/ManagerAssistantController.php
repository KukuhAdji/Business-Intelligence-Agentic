<?php

namespace App\Http\Controllers\Manager;

use App\Contracts\AiServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\ManagerChatSession;
use App\Models\Reservation;
use App\Models\StockAlert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ManagerAssistantController extends Controller
{
    public function __construct(
        private readonly AiServiceInterface $aiService,
    ) {}

    public function index(Request $request): View
    {
        $allSessions = ManagerChatSession::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('created_at')
            ->get();

        $threads = $allSessions
            ->groupBy(fn (ManagerChatSession $s): string => $s->thread_id ?: 'legacy')
            ->map(function ($group, string $threadId): array {
                $first = $group->first();
                $last = $group->last();
                $fallbackTitle = $threadId === 'legacy'
                    ? 'Riwayat Sebelumnya'
                    : Str::limit((string) $first->message_text, 44, '...');

                return [
                    'id' => $threadId,
                    'title' => (string) ($last->thread_title ?: $first->thread_title ?: $fallbackTitle),
                    'updated_at' => $last->created_at?->translatedFormat('d M H:i'),
                    'updated_ts' => $last->created_at?->timestamp ?? 0,
                    'messages' => $group->map(fn (ManagerChatSession $s): array => [
                        'id' => $s->id,
                        'message_text' => $s->message_text,
                        'reply_text' => $s->reply_text,
                        'intent' => $s->intent,
                        'status' => $s->status,
                        'tool_steps' => $s->tool_steps ?? [],
                        'execution_result' => $s->execution_result,
                        'execution_ms' => $s->execution_ms,
                        'created_at' => $s->created_at?->translatedFormat('d M Y H:i'),
                        'traceOpen' => false,
                        'thinkingOpen' => false,
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('updated_ts')
            ->values()
            ->all();

        $lowStockCount = Ingredient::query()
            ->where('is_active', true)
            ->whereColumn('current_stock', '<=', 'reorder_point')
            ->count();

        $activeAlertsCount = StockAlert::query()
            ->whereIn('status', [StockAlert::STATUS_NOTIFIED_OWNER, StockAlert::STATUS_PO_DISPATCHED])
            ->count();

        $todayBookingsCount = Reservation::query()
            ->whereDate('start_time', today())
            ->whereIn('status', [
                Reservation::STATUS_AWAITING_CONFIRMATION,
                Reservation::STATUS_PENDING_APPROVAL,
                Reservation::STATUS_CONFIRMED,
            ])
            ->count();

        $quickPrompts = [
            'Tampilkan ringkasan operasional, omset 30 hari terakhir, dan proyeksi N-HiTS ke depan',
            'Menu apa saja yang paling laris dalam 14 hari terakhir lengkap dengan jumlah terjual dan omsetnya?',
            'Cek bahan baku yang stoknya di bawah ROP beserta status peringatan stok terbaru',
            'Tampilkan daftar menu kopi beserta harga jual, HPP, dan margin kotornya',
        ];

        return view('manager.assistant', [
            'threads' => $threads,
            'lowStockCount' => $lowStockCount,
            'activeAlertsCount' => $activeAlertsCount,
            'todayBookingsCount' => $todayBookingsCount,
            'quickPrompts' => $quickPrompts,
            'initialMessage' => trim((string) $request->query('q', '')),
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:1500'],
            'thread_id' => ['nullable', 'string', 'max:64'],
        ], [
            'message.required' => 'Tuliskan pertanyaan untuk Asisten Operasional AI.',
        ]);

        $user = $request->user();
        $messageText = trim(strip_tags((string) $validated['message']));
        $incomingThreadId = isset($validated['thread_id']) ? trim((string) $validated['thread_id']) : '';

        $isNewThread = $incomingThreadId === '';
        $threadId = $isNewThread ? 'mgr-'.Str::lower(Str::random(10)) : $incomingThreadId;

        $historyMessages = [];
        $existingTitle = null;

        if (! $isNewThread) {
            $previousTurns = ManagerChatSession::query()
                ->where('user_id', $user->id)
                ->when(
                    $threadId === 'legacy',
                    fn ($q) => $q->whereNull('thread_id'),
                    fn ($q) => $q->where('thread_id', $threadId),
                )
                ->latest()
                ->limit(40)
                ->get()
                ->reverse();

            foreach ($previousTurns as $turn) {
                if ($turn->thread_title) {
                    $existingTitle = $turn->thread_title;
                }
                $historyMessages[] = ['role' => 'user', 'content' => (string) $turn->message_text];
                $historyMessages[] = ['role' => 'assistant', 'content' => (string) $turn->reply_text];
            }
        }

        $startedAt = microtime(true);

        $response = $this->aiService->executeManagerChat($user->id, $messageText, [
            'user_name' => $user->name,
            'role' => $user->role,
            'thread_id' => $threadId,
            'history' => $historyMessages,
            'generate_title' => $existingTitle === null,
        ]);

        $threadTitle = $existingTitle;
        if ($threadTitle === null) {
            $aiTitle = trim((string) ($response['thread_title'] ?? ''));
            $threadTitle = $aiTitle !== ''
                ? Str::limit($aiTitle, 120, '')
                : Str::limit($messageText, 48, '...');
        }

        $latencyMs = (int) ($response['latency_ms'] ?? round((microtime(true) - $startedAt) * 1000));
        $status = (string) ($response['status'] ?? (($response['ai_connected'] ?? false) ? 'completed' : 'failed'));

        $session = ManagerChatSession::create([
            'user_id' => $user->id,
            'thread_id' => $threadId === 'legacy' ? null : $threadId,
            'thread_title' => $threadTitle,
            'message_text' => $messageText,
            'intent' => (string) ($response['intent'] ?? 'general_manager_qa'),
            'tool_steps' => is_array($response['tool_steps'] ?? null) ? $response['tool_steps'] : [],
            'execution_result' => is_array($response['execution_result'] ?? null) ? $response['execution_result'] : null,
            'reply_text' => (string) ($response['reply_text'] ?? 'Pertanyaan telah diproses.'),
            'status' => $status,
            'execution_ms' => $latencyMs,
        ]);

        return response()->json([
            'id' => $session->id,
            'thread_id' => $threadId,
            'thread_title' => $threadTitle,
            'ai_connected' => (bool) ($response['ai_connected'] ?? false),
            'intent' => $session->intent,
            'status' => $session->status,
            'tool_steps' => $session->tool_steps,
            'reply_text' => $session->reply_text,
            'execution_result' => $session->execution_result,
            'execution_ms' => $session->execution_ms,
            'created_at' => $session->created_at?->translatedFormat('d M Y H:i'),
            'updated_at' => $session->created_at?->translatedFormat('d M H:i'),
        ]);
    }

    public function renameThread(Request $request, string $threadId): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $title = trim(strip_tags((string) $validated['title']));

        ManagerChatSession::query()
            ->where('user_id', $request->user()->id)
            ->when(
                $threadId === 'legacy',
                fn ($q) => $q->whereNull('thread_id'),
                fn ($q) => $q->where('thread_id', $threadId),
            )
            ->update(['thread_title' => $title]);

        return response()->json([
            'thread_id' => $threadId,
            'title' => $title,
        ]);
    }

    public function deleteThread(Request $request, string $threadId): JsonResponse
    {
        ManagerChatSession::query()
            ->where('user_id', $request->user()->id)
            ->when(
                $threadId === 'legacy',
                fn ($q) => $q->whereNull('thread_id'),
                fn ($q) => $q->where('thread_id', $threadId),
            )
            ->delete();

        return response()->json([
            'deleted' => true,
            'thread_id' => $threadId,
        ]);
    }
}
