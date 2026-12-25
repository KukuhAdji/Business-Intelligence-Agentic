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

        if (in_array($status, ['success', 'failed', 'blocked', 'pending'], true)) {
            $query->where('status', $status);
        }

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

        $totalLogs = AgentAuditLog::count();
        $slaStats = [
            'total_logs' => $totalLogs,
            'avg_execution_ms' => (int) round((float) (AgentAuditLog::avg('execution_ms') ?? 0)),
            'sla_compliant_pct' => $totalLogs > 0
                ? round((AgentAuditLog::where('execution_ms', '<', 30000)->count() / $totalLogs) * 100, 1)
                : 100.0,
            'blocked_count' => AgentAuditLog::where('status', 'blocked')->count(),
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
}
