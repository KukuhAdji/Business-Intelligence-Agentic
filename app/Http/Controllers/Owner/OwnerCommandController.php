<?php

namespace App\Http\Controllers\Owner;

use App\Contracts\AiServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\AgentMemory;
use App\Models\BusinessRule;
use App\Models\OwnerCommandSession;
use App\Models\PartnershipInquiry;
use App\Models\StockAlert;
use App\Models\SupplierOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OwnerCommandController extends Controller
{
    public function __construct(
        private readonly AiServiceInterface $aiService,
    ) {}

    public function index(Request $request): View
    {
        $allSessions = OwnerCommandSession::query()
            ->where('owner_id', $request->user()->id)
            ->orderBy('created_at')
            ->get();

        $threads = $allSessions
            ->groupBy(fn (OwnerCommandSession $s): string => $s->thread_id ?: 'legacy')
            ->map(function ($group, string $threadId): array {
                $first = $group->first();
                $last = $group->last();
                $fallbackTitle = $threadId === 'legacy'
                    ? 'Riwayat Sebelumnya'
                    : Str::limit((string) $first->command_text, 44, '...');

                return [
                    'id' => $threadId,
                    'title' => (string) ($last->thread_title ?: $first->thread_title ?: $fallbackTitle),
                    'updated_at' => $last->created_at?->translatedFormat('d M H:i'),
                    'updated_ts' => $last->created_at?->timestamp ?? 0,
                    'messages' => $group->map(fn (OwnerCommandSession $s): array => [
                        'id' => $s->id,
                        'command_text' => $s->command_text,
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

        $pendingAlerts = StockAlert::query()
            ->with(['ingredient.preferredSupplier', 'supplierOrders'])
            ->whereIn('status', [StockAlert::STATUS_NOTIFIED_OWNER, StockAlert::STATUS_PO_DISPATCHED])
            ->orderByRaw("CASE WHEN severity = 'critical' THEN 0 ELSE 1 END")
            ->limit(6)
            ->get();

        $draftOrders = SupplierOrder::query()
            ->with('supplier')
            ->whereIn('status', [SupplierOrder::STATUS_DRAFT, SupplierOrder::STATUS_REJECTED_BY_SUPPLIER])
            ->latest()
            ->limit(6)
            ->get();

        $pendingPartnerships = PartnershipInquiry::query()
            ->whereIn('status', PartnershipInquiry::PENDING_OWNER_STATUSES)
            ->orderByDesc('fit_score')
            ->limit(5)
            ->get();

        $pendingProposals = AgentActionProposal::query()
            ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (AgentActionProposal $p): array => [
                'id' => $p->id,
                'proposal_code' => $p->proposal_code,
                'proposal_type' => $p->proposal_type,
                'title' => $p->title,
                'summary' => $p->summary,
                'tier' => $p->tier,
                'payload' => $p->payload ?? [],
                'created_at' => $p->created_at?->translatedFormat('d M H:i'),
            ])->values()->all();

        $rules = BusinessRule::query()->orderBy('id')->get();

        $quickPrompts = [];
        if ($draftOrders->isNotEmpty()) {
            $firstOrder = $draftOrders->first();
            $quickPrompts[] = "Kirim PO {$firstOrder->po_code} ke {$firstOrder->supplier?->name} sekarang untuk stok bulan depan";
        }
        if ($pendingAlerts->isNotEmpty()) {
            $quickPrompts[] = 'Eksekusi semua draf PO peringatan stok bulan depan dan hubungi mitra pemasoknya sekarang';
        }
        if ($pendingPartnerships->isNotEmpty()) {
            $firstPartner = $pendingPartnerships->first();
            $quickPrompts[] = "Setujui proposal kerja sama {$firstPartner->inquiry_code} ({$firstPartner->organization_name}) dan kunci Meeting Corner VIP jam 18:00-21:00";
        }
        $quickPrompts[] = 'Tampilkan ringkasan kondisi bisnis, margin kotor, dan status pasokan mitra saat ini';
        $quickPrompts[] = 'Buatkan promo bundling croissant dan kopi untuk akhir pekan dengan margin minimal 38%';

        return view('owner.command-center', [
            'threads' => $threads,
            'sessions' => $allSessions->take(-15)->values(),
            'pendingProposals' => $pendingProposals,
            'pendingAlerts' => $pendingAlerts,
            'draftOrders' => $draftOrders,
            'pendingPartnerships' => $pendingPartnerships,
            'rules' => $rules,
            'quickPrompts' => array_slice($quickPrompts, 0, 4),
            'initialCommand' => trim((string) $request->query('cmd', '')),
        ]);
    }

    public function execute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'command' => ['required', 'string', 'min:2', 'max:1500'],
            'thread_id' => ['nullable', 'string', 'max:64'],
        ], [
            'command.required' => 'Tuliskan perintah untuk Executive Command Agent.',
        ]);

        $owner = $request->user();
        $commandText = trim(strip_tags((string) $validated['command']));
        $incomingThreadId = isset($validated['thread_id']) ? trim((string) $validated['thread_id']) : '';

        $isNewThread = $incomingThreadId === '';
        $threadId = $isNewThread ? 'thr-'.Str::lower(Str::random(10)) : $incomingThreadId;

        $historyMessages = [];
        $existingTitle = null;

        if (! $isNewThread) {
            $previousTurns = OwnerCommandSession::query()
                ->where('owner_id', $owner->id)
                ->when(
                    $threadId === 'legacy',
                    fn ($q) => $q->whereNull('thread_id'),
                    fn ($q) => $q->where('thread_id', $threadId),
                )
                ->latest()
                ->limit(60)
                ->get()
                ->reverse();

            foreach ($previousTurns as $turn) {
                if ($turn->thread_title) {
                    $existingTitle = $turn->thread_title;
                }
                $historyMessages[] = ['role' => 'user', 'content' => (string) $turn->command_text];
                $historyMessages[] = ['role' => 'assistant', 'content' => (string) $turn->reply_text];
            }
        }

        $startedAt = microtime(true);

        $response = $this->aiService->executeOwnerCommand($owner->id, $commandText, [
            'owner_name' => $owner->name,
            'owner_email' => $owner->email,
            'thread_id' => $threadId,
            'history' => $historyMessages,
            'generate_title' => $existingTitle === null,
        ]);

        $threadTitle = $existingTitle;
        if ($threadTitle === null) {
            $aiTitle = trim((string) ($response['thread_title'] ?? ''));
            $threadTitle = $aiTitle !== ''
                ? Str::limit($aiTitle, 120, '')
                : Str::limit($commandText, 48, '...');
        }

        $latencyMs = (int) ($response['latency_ms'] ?? round((microtime(true) - $startedAt) * 1000));
        $status = (string) ($response['status'] ?? (($response['ai_connected'] ?? false) ? 'completed' : 'failed'));

        $session = OwnerCommandSession::create([
            'owner_id' => $owner->id,
            'thread_id' => $threadId === 'legacy' ? null : $threadId,
            'thread_title' => $threadTitle,
            'command_text' => $commandText,
            'intent' => (string) ($response['intent'] ?? 'general_executive'),
            'tool_steps' => is_array($response['tool_steps'] ?? null) ? $response['tool_steps'] : [],
            'execution_result' => is_array($response['execution_result'] ?? null) ? $response['execution_result'] : null,
            'reply_text' => (string) ($response['reply_text'] ?? 'Perintah telah diproses.'),
            'status' => $status,
            'execution_ms' => $latencyMs,
        ]);

        $latestPendingProposals = AgentActionProposal::query()
            ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (AgentActionProposal $p): array => [
                'id' => $p->id,
                'proposal_code' => $p->proposal_code,
                'proposal_type' => $p->proposal_type,
                'title' => $p->title,
                'summary' => $p->summary,
                'tier' => $p->tier,
                'payload' => $p->payload ?? [],
                'created_at' => $p->created_at?->translatedFormat('d M H:i'),
            ])->values()->all();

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
            'pending_proposals' => $latestPendingProposals,
        ]);
    }

    public function decideProposal(Request $request, AgentActionProposal $proposal): JsonResponse
    {
        Gate::authorize('decide', $proposal);

        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'rejection_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $decision = (string) $validated['decision'];
        $owner = $request->user();
        $rejectionReason = null;

        $txOutcome = DB::transaction(function () use ($proposal, $decision, $validated, $owner, &$rejectionReason): array {
            /** @var AgentActionProposal $locked */
            $locked = AgentActionProposal::query()->lockForUpdate()->findOrFail($proposal->id);

            if ($locked->status !== AgentActionProposal::STATUS_PENDING_APPROVAL) {
                return [
                    'error' => 'Proposal ini sudah diproses sebelumnya.',
                    'status_code' => 422,
                    'proposal' => $locked,
                ];
            }

            if ($decision === 'approve') {
                $guardrailError = $this->validateProposalGuardrails($locked);
                if ($guardrailError !== null) {
                    AgentAuditLog::create([
                        'tool_name' => 'owner_proposal_decision',
                        'actor_type' => 'user',
                        'actor_id' => $owner->id,
                        'tier' => $locked->tier ?? 2,
                        'status' => 'blocked',
                        'input_summary' => ['proposal_code' => $locked->proposal_code, 'decision' => $decision],
                        'output_summary' => ['reason' => $guardrailError],
                        'execution_ms' => 1,
                        'created_at' => now(),
                    ]);

                    return [
                        'error' => $guardrailError,
                        'status_code' => 422,
                        'proposal' => $locked,
                    ];
                }

                $locked->update([
                    'status' => AgentActionProposal::STATUS_EXECUTED,
                    'decided_by' => $owner->id,
                    'decided_at' => now(),
                    'executed_at' => now(),
                ]);
            } else {
                $rejectionReason = trim(strip_tags((string) ($validated['rejection_reason'] ?? ''))) ?: 'Ditolak oleh Pemilik.';
                $locked->update([
                    'status' => AgentActionProposal::STATUS_REJECTED,
                    'rejection_reason' => $rejectionReason,
                    'decided_by' => $owner->id,
                    'decided_at' => now(),
                ]);

                AgentMemory::create([
                    'category' => 'rejection_reason',
                    'reference_type' => AgentActionProposal::class,
                    'reference_id' => $locked->id,
                    'content' => $rejectionReason,
                    'metadata' => [
                        'proposal_code' => $locked->proposal_code,
                        'proposal_type' => $locked->proposal_type,
                    ],
                    'created_by' => $owner->id,
                ]);
            }

            AgentAuditLog::create([
                'tool_name' => 'owner_proposal_decision',
                'actor_type' => 'user',
                'actor_id' => $owner->id,
                'tier' => $locked->tier ?? 2,
                'status' => 'success',
                'input_summary' => ['proposal_code' => $locked->proposal_code, 'decision' => $decision],
                'output_summary' => ['status' => $locked->status, 'title' => $locked->title],
                'execution_ms' => 1,
                'created_at' => now(),
            ]);

            return ['error' => null, 'status_code' => 200, 'proposal' => $locked->fresh()];
        });

        /** @var AgentActionProposal $updated */
        $updated = $txOutcome['proposal'];

        if ($txOutcome['error'] !== null) {
            return response()->json([
                'message' => $txOutcome['error'],
                'status' => $updated->status,
            ], $txOutcome['status_code']);
        }

        if ($updated->ai_proposal_ref) {
            $this->aiService->resumeProposalDecision(
                aiProposalRef: $updated->ai_proposal_ref,
                decision: $decision,
                editedPayload: null,
                rejectionReason: $rejectionReason,
                decidedByUserId: $owner->id,
            );
        }

        return response()->json([
            'id' => $updated->id,
            'proposal_code' => $updated->proposal_code,
            'status' => $updated->status,
        ]);
    }

    private function validateProposalGuardrails(AgentActionProposal $proposal): ?string
    {
        $payload = is_array($proposal->payload) ? $proposal->payload : [];

        if ($proposal->proposal_type === 'promo_bundling' && isset($payload['estimated_margin_pct'])) {
            $minMargin = (float) BusinessRule::getScalar('min_promo_margin_pct', 35.0);
            $estMargin = (float) $payload['estimated_margin_pct'];
            if ($estMargin < $minMargin) {
                return "Diblokir guardrail: estimasi margin promo ({$estMargin}%) di bawah batas minimum ({$minMargin}%).";
            }
        }

        if ($proposal->proposal_type === 'po' && isset($payload['total_idr'])) {
            $plafonPo = (int) BusinessRule::getScalar('plafon_po_idr', 15_000_000);
            $totalIdr = (int) $payload['total_idr'];
            if ($totalIdr > $plafonPo) {
                return 'Diblokir guardrail: nilai PO Rp '.number_format($totalIdr, 0, ',', '.').' melebihi plafon Rp '.number_format($plafonPo, 0, ',', '.').'.';
            }
        }

        return null;
    }

    public function renameThread(Request $request, string $threadId): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $title = trim(strip_tags((string) $validated['title']));

        OwnerCommandSession::query()
            ->where('owner_id', $request->user()->id)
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
        OwnerCommandSession::query()
            ->where('owner_id', $request->user()->id)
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
