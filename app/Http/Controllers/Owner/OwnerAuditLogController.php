<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\AgentAuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OwnerAuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $toolName = trim((string) $request->query('tool_name', ''));
        $actorType = (string) $request->query('actor_type', 'all');
        $tier = (string) $request->query('tier', 'all');
        $status = (string) $request->query('status', 'all');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $query = AgentAuditLog::query()->with('actor');

        if ($toolName !== '') {
            $query->where('tool_name', $toolName);
        }

        if (in_array($actorType, ['agent', 'user'], true)) {
            $query->where('actor_type', $actorType);
        }

        if (in_array($tier, ['1', '2', '3'], true)) {
            $query->where('tier', (int) $tier);
        }

        if (in_array($status, ['success', 'partial', 'failed', 'blocked', 'pending'], true)) {
            $query->where('status', $status);
        }

        $dateFrom = $this->normalizeIsoDate($dateFrom);
        $dateTo = $this->normalizeIsoDate($dateTo);

        if ($dateFrom !== '') {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $logs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $toolOptions = AgentAuditLog::query()
            ->select('tool_name')
            ->distinct()
            ->orderBy('tool_name')
            ->pluck('tool_name');

        $agg = AgentAuditLog::query()
            ->selectRaw('COUNT(*) as total_logs')
            ->selectRaw('AVG(execution_ms) as avg_execution_ms')
            ->selectRaw('SUM(CASE WHEN execution_ms < 30000 THEN 1 ELSE 0 END) as sla_compliant_count')
            ->selectRaw("SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) as blocked_count")
            ->first();

        $totalLogs = (int) ($agg->total_logs ?? 0);
        $slaStats = [
            'total_logs' => $totalLogs,
            'avg_execution_ms' => (int) round((float) ($agg->avg_execution_ms ?? 0)),
            'sla_compliant_pct' => $totalLogs > 0
                ? round((((int) ($agg->sla_compliant_count ?? 0)) / $totalLogs) * 100, 1)
                : 100.0,
            'blocked_count' => (int) ($agg->blocked_count ?? 0),
        ];

        return view('owner.audit-log', [
            'logs' => $logs,
            'toolOptions' => $toolOptions,
            'slaStats' => $slaStats,
            'filters' => [
                'tool_name' => $toolName,
                'actor_type' => $actorType,
                'tier' => $tier,
                'status' => $status,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    private function normalizeIsoDate(string $raw): string
    {
        $trimmed = trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $m) !== 1) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $trimmed : '';
    }
}
