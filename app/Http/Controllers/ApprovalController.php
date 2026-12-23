<?php

namespace App\Http\Controllers;

use App\Http\Requests\Approval\ApproveProposalRequest;
use App\Http\Requests\Approval\EditApproveProposalRequest;
use App\Http\Requests\Approval\RejectProposalRequest;
use App\Models\AgentActionProposal;
use App\Models\BusinessRule;
use App\Models\Ingredient;
use App\Services\ProposalDecisionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function __construct(
        private readonly ProposalDecisionService $decisionService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AgentActionProposal::class);

        $status = (string) $request->query('status', 'pending_approval');
        $type = (string) $request->query('type', 'all');
        $tier = (string) $request->query('tier', 'all');
        $confidence = (string) $request->query('confidence', 'all');

        $query = AgentActionProposal::query()->with('decider');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($type !== 'all') {
            if ($type === 'partnership') {
                $query->whereIn('proposal_type', ['partnership_reply', 'partnership_decision']);
            } else {
                $query->where('proposal_type', $type);
            }
        }

        if (in_array($tier, ['1', '2', '3'], true)) {
            $query->where('tier', (int) $tier);
        }

        if ($confidence === 'low_confidence') {
            $query->where(function ($q): void {
                $q->where('confidence_level', 'low_confidence')
                    ->orWhere('is_escalated_by_gate', true);
            });
        }

        $proposals = $query
            ->orderByRaw("CASE WHEN status = 'pending_approval' THEN 0 ELSE 1 END")
            ->orderByDesc('tier')
            ->latest()
            ->get();

        // Preload ingredients by SKU for live stock & ROP evidence on PO proposals
        $poSkus = $proposals
            ->where('proposal_type', 'po')
            ->flatMap(fn (AgentActionProposal $p): array => collect($p->payload['items'] ?? [])
                ->pluck('ingredient_sku')
                ->filter()
                ->all())
            ->unique()
            ->values();

        $ingredientsBySku = Ingredient::query()
            ->with('preferredSupplier')
            ->whereIn('sku', $poSkus)
            ->get()
            ->keyBy('sku');

        $plafonPoIdr = (int) (BusinessRule::where('key', 'plafon_po_idr')->value('value')['amount'] ?? 15000000);
        $minPromoMarginPct = (float) (BusinessRule::where('key', 'min_promo_margin_pct')->value('value')['percentage'] ?? 35.0);

        $user = $request->user();
        $enrichedProposals = $proposals->map(function (AgentActionProposal $p) use ($ingredientsBySku, $user): array {
            $effectivePayload = is_array($p->edited_payload) ? $p->edited_payload : (is_array($p->payload) ? $p->payload : []);
            $evidenceItems = [];

            if ($p->proposal_type === 'po') {
                foreach (($effectivePayload['items'] ?? []) as $item) {
                    $sku = (string) ($item['ingredient_sku'] ?? '');
                    $ing = $ingredientsBySku->get($sku);
                    $evidenceItems[] = [
                        'sku' => $sku,
                        'name' => (string) ($item['ingredient_name'] ?? $ing?->name ?? $sku),
                        'quantity' => (int) ($item['quantity'] ?? 0),
                        'unit' => (string) ($item['unit'] ?? $ing?->unit ?? 'unit'),
                        'unit_cost_idr' => (int) ($item['unit_cost_idr'] ?? $ing?->unit_cost_idr ?? 0),
                        'subtotal_idr' => (int) ($item['subtotal_idr'] ?? 0),
                        'current_stock' => $ing ? (float) $ing->current_stock : null,
                        'reorder_point' => $ing ? (float) $ing->reorder_point : null,
                        'supplier_name' => (string) ($effectivePayload['supplier_name'] ?? $ing?->preferredSupplier?->name ?? '-'),
                    ];
                }
            }

            $canDecide = $user ? Gate::forUser($user)->allows('decide', $p) : false;

            return [
                'id' => $p->id,
                'proposal_code' => $p->proposal_code,
                'proposal_type' => $p->proposal_type,
                'type_label' => match ($p->proposal_type) {
                    'po' => 'Purchase Order (PO)',
                    'promo' => 'Promo & Bundling',
                    'partnership_reply' => 'Klarifikasi Kemitraan',
                    'partnership_decision' => 'Keputusan Kemitraan',
                    'reservation' => 'Reservasi Meja',
                    default => ucfirst($p->proposal_type),
                },
                'tier' => $p->tier,
                'status' => $p->status,
                'title' => $p->title,
                'summary' => $p->summary,
                'payload' => $p->payload,
                'edited_payload' => $p->edited_payload,
                'effective_payload' => $effectivePayload,
                'evidence_items' => $evidenceItems,
                'confidence_level' => $p->confidence_level,
                'is_escalated_by_gate' => $p->is_escalated_by_gate,
                'is_low_confidence' => $p->confidence_level === 'low_confidence' || $p->is_escalated_by_gate,
                'rejection_reason' => $p->rejection_reason,
                'decider_name' => $p->decider?->name,
                'decided_at' => $p->decided_at?->translatedFormat('d M Y H:i'),
                'executed_at' => $p->executed_at?->translatedFormat('d M Y H:i'),
                'latency_ms' => $p->latency_ms,
                'created_at' => $p->created_at?->translatedFormat('d M Y H:i'),
                'can_decide' => $canDecide,
                'requires_owner' => $p->tier >= 3 || $p->is_escalated_by_gate || in_array($p->proposal_type, ['po', 'partnership_decision'], true),
                'approve_url' => route('approvals.approve', $p),
                'edit_approve_url' => route('approvals.edit-approve', $p),
                'reject_url' => route('approvals.reject', $p),
                'print_po_url' => $p->proposal_type === 'po' && in_array($p->status, ['approved', 'executed'], true)
                    ? route('approvals.po-print', $p)
                    : null,
            ];
        })->values();

        $counts = [
            'pending' => AgentActionProposal::where('status', 'pending_approval')->count(),
            'tier3_pending' => AgentActionProposal::where('status', 'pending_approval')->where('tier', 3)->count(),
            'low_confidence' => AgentActionProposal::where('status', 'pending_approval')
                ->where(fn ($q) => $q->where('confidence_level', 'low_confidence')->orWhere('is_escalated_by_gate', true))
                ->count(),
            'executed' => AgentActionProposal::whereIn('status', ['approved', 'executed'])->count(),
        ];

        return view('approvals.index', [
            'proposals' => $enrichedProposals,
            'counts' => $counts,
            'filters' => [
                'status' => $status,
                'type' => $type,
                'tier' => $tier,
                'confidence' => $confidence,
            ],
            'plafonPoIdr' => $plafonPoIdr,
            'minPromoMarginPct' => $minPromoMarginPct,
            'selectedId' => $request->integer('selected') ?: ($enrichedProposals->first()['id'] ?? null),
        ]);
    }

    public function scan(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', AgentActionProposal::class);

        $result = $this->decisionService->scanProactiveOps($request->user());

        $flashKey = $result['ai_connected'] ? 'success' : 'warning';

        return redirect()
            ->route('approvals.index', ['status' => 'pending_approval'])
            ->with($flashKey, $result['message']);
    }

    public function approve(ApproveProposalRequest $request, AgentActionProposal $proposal): RedirectResponse
    {
        $result = $this->decisionService->approve($proposal, $request->user());

        $redirect = redirect()
            ->route('approvals.index', ['status' => 'all', 'selected' => $proposal->id])
            ->with('success', "Usulan {$proposal->proposal_code} berhasil disetujui dan dieksekusi.");

        if ($result['warning']) {
            $redirect->with('warning', $result['warning']);
        }

        return $redirect;
    }

    public function editApprove(EditApproveProposalRequest $request, AgentActionProposal $proposal): RedirectResponse
    {
        $result = $this->decisionService->editAndApprove($proposal, $request->user(), $request->validated());

        $redirect = redirect()
            ->route('approvals.index', ['status' => 'all', 'selected' => $proposal->id])
            ->with('success', "Usulan {$proposal->proposal_code} berhasil diubah dan disetujui.");

        if ($result['warning']) {
            $redirect->with('warning', $result['warning']);
        }

        return $redirect;
    }

    public function reject(RejectProposalRequest $request, AgentActionProposal $proposal): RedirectResponse
    {
        $result = $this->decisionService->reject(
            $proposal,
            $request->user(),
            (string) $request->validated('rejection_reason')
        );

        $redirect = redirect()
            ->route('approvals.index', ['status' => 'all', 'selected' => $proposal->id])
            ->with('success', "Usulan {$proposal->proposal_code} ditolak dan alasan penolakan telah disimpan ke memori agen.");

        if ($result['warning']) {
            $redirect->with('warning', $result['warning']);
        }

        return $redirect;
    }

    public function printPo(AgentActionProposal $proposal): View
    {
        Gate::authorize('view', $proposal);

        abort_unless(
            $proposal->proposal_type === 'po' && in_array($proposal->status, ['approved', 'executed'], true),
            404,
            'Draf PO siap cetak hanya tersedia untuk usulan PO yang telah disetujui.'
        );

        $proposal->load('decider');
        $effectivePayload = is_array($proposal->edited_payload) ? $proposal->edited_payload : (is_array($proposal->payload) ? $proposal->payload : []);

        return view('approvals.po-print', [
            'proposal' => $proposal,
            'payload' => $effectivePayload,
        ]);
    }
}
