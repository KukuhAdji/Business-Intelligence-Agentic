<?php

namespace App\Http\Controllers\Owner;

use App\Contracts\AiServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\BusinessRule;
use App\Models\OwnerCommandSession;
use App\Models\PartnershipInquiry;
use App\Models\StockAlert;
use App\Models\SupplierOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OwnerCommandController extends Controller
{
    public function __construct(
        private readonly AiServiceInterface $aiService,
    ) {}

    public function index(Request $request): View
    {
        $sessions = OwnerCommandSession::query()
            ->where('owner_id', $request->user()->id)
            ->latest()
            ->limit(15)
            ->get()
            ->reverse()
            ->values();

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
            ->whereIn('status', ['clarification_pending', 'pending_decision'])
            ->orderByDesc('fit_score')
            ->limit(5)
            ->get();

        $rules = BusinessRule::query()->orderBy('id')->get();

        // Contextual quick command suggestions grounded in live DB records.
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
            'sessions' => $sessions,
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
            'command' => ['required', 'string', 'min:4', 'max:1000'],
        ], [
            'command.required' => 'Tuliskan perintah untuk Executive Command Agent.',
        ]);

        $owner = $request->user();
        $commandText = trim(strip_tags((string) $validated['command']));
        $startedAt = microtime(true);

        $response = $this->aiService->executeOwnerCommand($owner->id, $commandText, [
            'owner_name' => $owner->name,
            'owner_email' => $owner->email,
        ]);

        $latencyMs = (int) ($response['latency_ms'] ?? round((microtime(true) - $startedAt) * 1000));
        $status = (string) ($response['status'] ?? (($response['ai_connected'] ?? false) ? 'completed' : 'failed'));

        $session = OwnerCommandSession::create([
            'owner_id' => $owner->id,
            'command_text' => $commandText,
            'intent' => (string) ($response['intent'] ?? 'general_executive'),
            'tool_steps' => is_array($response['tool_steps'] ?? null) ? $response['tool_steps'] : [],
            'execution_result' => is_array($response['execution_result'] ?? null) ? $response['execution_result'] : null,
            'reply_text' => (string) ($response['reply_text'] ?? 'Perintah telah diproses.'),
            'status' => $status,
            'execution_ms' => $latencyMs,
        ]);

        return response()->json([
            'id' => $session->id,
            'ai_connected' => (bool) ($response['ai_connected'] ?? false),
            'intent' => $session->intent,
            'status' => $session->status,
            'tool_steps' => $session->tool_steps,
            'reply_text' => $session->reply_text,
            'execution_result' => $session->execution_result,
            'execution_ms' => $session->execution_ms,
            'created_at' => $session->created_at?->translatedFormat('d M Y H:i'),
        ]);
    }
}
