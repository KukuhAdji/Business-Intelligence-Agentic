<?php

namespace App\Services;

use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\AgentMemory;
use App\Models\BusinessRule;
use App\Models\CafeTable;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationBookingService
{
    /**
     * Find available tables for the given time window and party size.
     *
     * @return Collection<int, CafeTable>
     */
    public function findAvailableTables(
        Carbon $startTime,
        Carbon $endTime,
        int $partySize,
        ?string $preferredArea = null,
    ): Collection {
        $busyTableIds = Reservation::query()
            ->whereIn('status', ['pending_approval', 'confirmed'])
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->pluck('table_id');

        $query = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->where('capacity', '>=', $partySize)
            ->whereNotIn('id', $busyTableIds)
            ->orderBy('capacity');

        if ($preferredArea !== null && $preferredArea !== '') {
            $query->orderByRaw('CASE WHEN area = ? THEN 0 ELSE 1 END', [$preferredArea]);
        }

        return $query->get(['id', 'code', 'name', 'capacity', 'area', 'status']);
    }

    /**
     * Suggest up to 3 alternative time slots when the requested slot is full.
     *
     * @return array<int, array<string, mixed>>
     */
    public function suggestAlternativeSlots(
        Carbon $requestedStart,
        int $durationMinutes,
        int $partySize,
        ?string $preferredArea = null,
    ): array {
        $offsets = [60, 120, -60, -120, 1440, 1500];
        $suggestions = [];

        foreach ($offsets as $offsetMinutes) {
            $candidateStart = $requestedStart->copy()->addMinutes($offsetMinutes);
            $candidateEnd = $candidateStart->copy()->addMinutes($durationMinutes);

            // Operating hours: 08:00 - 22:00 WIB
            if ($candidateStart->hour < 8 || $candidateEnd->hour > 22 || ($candidateEnd->hour === 22 && $candidateEnd->minute > 0)) {
                continue;
            }
            if ($candidateStart->isPast()) {
                continue;
            }

            $tables = $this->findAvailableTables($candidateStart, $candidateEnd, $partySize, $preferredArea);
            if ($tables->isNotEmpty()) {
                $best = $tables->first();
                $suggestions[] = [
                    'start_time' => $candidateStart->toIso8601String(),
                    'end_time' => $candidateEnd->toIso8601String(),
                    'date' => $candidateStart->toDateString(),
                    'time' => $candidateStart->format('H:i'),
                    'label' => $candidateStart->translatedFormat('d M Y, H:i').'–'.$candidateEnd->format('H:i').' WIB',
                    'table_id' => $best->id,
                    'table_code' => $best->code,
                    'table_name' => $best->name,
                    'capacity' => $best->capacity,
                ];
            }

            if (count($suggestions) >= 3) {
                break;
            }
        }

        return $suggestions;
    }

    /**
     * Determine 3-tier routing rules for a reservation request.
     *
     * @return array{status: string, tier: int, auto_lock: bool, rule_label: string}
     */
    public function determineRouting(int $partySize, bool $isVip): array
    {
        $maxAuto = (int) (BusinessRule::where('key', 'max_auto_party_size')->value('value')['guests'] ?? 6);

        if ($isVip || $partySize > 15) {
            return [
                'status' => 'escalated',
                'tier' => 2,
                'auto_lock' => false,
                'rule_label' => $isVip
                    ? 'Tamu VIP: Eskalasi ke Manager (tanpa kunci otomatis)'
                    : 'Grup > 15 orang: Eskalasi ke Manager (tanpa kunci otomatis)',
            ];
        }

        if ($partySize > $maxAuto) {
            return [
                'status' => 'pending_approval',
                'tier' => 2,
                'auto_lock' => true,
                'rule_label' => 'Grup 7-15 orang: Antrean Persetujuan Manager (Tingkat 2)',
            ];
        }

        return [
            'status' => 'confirmed',
            'tier' => 1,
            'auto_lock' => true,
            'rule_label' => "Grup <= {$maxAuto} orang: Terkunci Otomatis (Tingkat 1)",
        ];
    }

    /**
     * Create a reservation with DB::transaction() + lockForUpdate() anti double-booking.
     *
     * @param  array{
     *     customer_name: string,
     *     contact: string,
     *     start_time: Carbon,
     *     end_time: Carbon,
     *     party_size: int,
     *     is_vip?: bool,
     *     table_id?: int|null,
     *     preferred_area?: string|null,
     *     notes?: string|null
     * }  $data
     * @return array{
     *     success: bool,
     *     conflict: bool,
     *     reservation: ?Reservation,
     *     routing: array<string, mixed>,
     *     alternatives: array<int, array<string, mixed>>,
     *     message: string
     * }
     */
    public function createBooking(array $data): array
    {
        $startedAt = microtime(true);
        $partySize = (int) $data['party_size'];
        $isVip = (bool) ($data['is_vip'] ?? false);
        $startTime = $data['start_time'];
        $endTime = $data['end_time'];
        $preferredArea = $data['preferred_area'] ?? null;
        $requestedTableId = isset($data['table_id']) ? (int) $data['table_id'] : null;

        $routing = $this->determineRouting($partySize, $isVip);

        try {
            $result = DB::transaction(function () use (
                $data,
                $partySize,
                $isVip,
                $startTime,
                $endTime,
                $preferredArea,
                $requestedTableId,
                $routing,
                $startedAt,
            ): array {
                if (! $routing['auto_lock']) {
                    // Escalated (> 15 pax or VIP): do NOT auto-lock table slot.
                    // Attach largest reference table (e.g. MC-02) for record keeping;
                    // status 'escalated' does not block other bookings.
                    $refTable = $requestedTableId
                        ? CafeTable::query()->find($requestedTableId)
                        : CafeTable::query()->orderByDesc('capacity')->first();

                    if (! $refTable) {
                        return [
                            'success' => false,
                            'conflict' => false,
                            'reservation' => null,
                            'routing' => $routing,
                            'alternatives' => [],
                            'message' => 'Belum ada data meja terdaftar di sistem.',
                        ];
                    }

                    $reservation = $this->persistReservationAndProposal(
                        data: $data,
                        table: $refTable,
                        routing: $routing,
                        startedAt: $startedAt,
                    );

                    return [
                        'success' => true,
                        'conflict' => false,
                        'reservation' => $reservation,
                        'routing' => $routing,
                        'alternatives' => [],
                        'message' => "Permintaan {$routing['rule_label']} dicatat dengan kode {$reservation->booking_code}. Store Manager akan menghubungi Anda untuk pengaturan ruang.",
                    ];
                }

                // Auto-lock path (Tier 1 <= 6 or Tier 2 7-15): lock table row & check overlap
                $lockedTable = $this->acquireLockedAvailableTable(
                    startTime: $startTime,
                    endTime: $endTime,
                    partySize: $partySize,
                    requestedTableId: $requestedTableId,
                    preferredArea: $preferredArea,
                );

                if (! $lockedTable) {
                    $durationMinutes = max(60, (int) $startTime->diffInMinutes($endTime));
                    $alternatives = $this->suggestAlternativeSlots($startTime, $durationMinutes, $partySize, $preferredArea);

                    return [
                        'success' => false,
                        'conflict' => true,
                        'reservation' => null,
                        'routing' => $routing,
                        'alternatives' => $alternatives,
                        'message' => 'Maaf, meja yang sesuai pada jam tersebut sudah terisi. Silakan pilih slot alternatif yang tersedia.',
                    ];
                }

                $reservation = $this->persistReservationAndProposal(
                    data: $data,
                    table: $lockedTable,
                    routing: $routing,
                    startedAt: $startedAt,
                );

                $msg = $reservation->status === 'confirmed'
                    ? "Reservasi otomatis dikonfirmasi! Kode pemesanan Anda: {$reservation->booking_code} ({$lockedTable->name})."
                    : "Reservasi masuk antrean persetujuan Store Manager (Tingkat 2). Kode pemesanan: {$reservation->booking_code} ({$lockedTable->name}).";

                return [
                    'success' => true,
                    'conflict' => false,
                    'reservation' => $reservation,
                    'routing' => $routing,
                    'alternatives' => [],
                    'message' => $msg,
                ];
            });

            return $result;
        } catch (QueryException $e) {
            // PostgreSQL exclusion constraint (23P01) fallback
            if ($e->getCode() === '23P01') {
                $durationMinutes = max(60, (int) $startTime->diffInMinutes($endTime));

                return [
                    'success' => false,
                    'conflict' => true,
                    'reservation' => null,
                    'routing' => $routing,
                    'alternatives' => $this->suggestAlternativeSlots($startTime, $durationMinutes, $partySize, $preferredArea),
                    'message' => 'Slot meja baru saja dipesan tamu lain. Silakan pilih slot alternatif di bawah ini.',
                ];
            }

            throw $e;
        }
    }

    /**
     * Confirm a pending/escalated reservation with lockForUpdate() overlap check.
     */
    public function confirmReservation(Reservation $reservation, User $actor): Reservation
    {
        $startedAt = microtime(true);

        return DB::transaction(function () use ($reservation, $actor, $startedAt): Reservation {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $table = CafeTable::query()->whereKey($locked->table_id)->lockForUpdate()->firstOrFail();

            $hasConflict = Reservation::query()
                ->where('table_id', $table->id)
                ->where('id', '!=', $locked->id)
                ->whereIn('status', ['pending_approval', 'confirmed'])
                ->where('start_time', '<', $locked->end_time)
                ->where('end_time', '>', $locked->start_time)
                ->lockForUpdate()
                ->exists();

            if ($hasConflict) {
                throw ValidationException::withMessages([
                    'reservation' => "Meja {$table->code} sudah memiliki reservasi aktif yang beririsan pada jam tersebut.",
                ]);
            }

            $locked->update([
                'status' => 'confirmed',
            ]);

            $this->syncLinkedProposal($locked->booking_code, AgentActionProposal::STATUS_EXECUTED, $actor);

            $this->recordAuditLog(
                toolName: 'reservation_confirm',
                actorType: 'user',
                actorId: $actor->id,
                tier: $locked->tier,
                inputSummary: [
                    'booking_code' => $locked->booking_code,
                    'table_code' => $table->code,
                ],
                outputSummary: ['status' => 'confirmed'],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return $locked->fresh(['table']);
        });
    }

    /**
     * Reject or cancel a reservation and store rejection reason if applicable.
     */
    public function rejectReservation(Reservation $reservation, User $actor, string $reason): Reservation
    {
        $startedAt = microtime(true);

        return DB::transaction(function () use ($reservation, $actor, $reason, $startedAt): Reservation {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $noteAppend = '[Ditolak/Dibatalkan: '.$reason.']';

            $locked->update([
                'status' => 'cancelled',
                'notes' => trim(($locked->notes ? $locked->notes.' ' : '').$noteAppend),
            ]);

            $this->syncLinkedProposal($locked->booking_code, AgentActionProposal::STATUS_REJECTED, $actor, $reason);

            AgentMemory::create([
                'category' => 'rejection_reason',
                'reference_type' => 'reservation',
                'reference_id' => $locked->id,
                'content' => "Reservasi {$locked->booking_code} ({$locked->party_size} org) ditolak: {$reason}",
                'created_by' => $actor->id,
            ]);

            $this->recordAuditLog(
                toolName: 'reservation_reject',
                actorType: 'user',
                actorId: $actor->id,
                tier: $locked->tier,
                inputSummary: ['booking_code' => $locked->booking_code],
                outputSummary: ['status' => 'cancelled', 'reason' => $reason],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return $locked->fresh(['table']);
        });
    }

    /**
     * Mark a reservation as escalated to Store Manager.
     */
    public function escalateReservation(Reservation $reservation, User $actor, ?string $note = null): Reservation
    {
        $startedAt = microtime(true);

        return DB::transaction(function () use ($reservation, $actor, $note, $startedAt): Reservation {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $noteAppend = $note ? "[Eskalasi oleh {$actor->name}: {$note}]" : "[Eskalasi oleh {$actor->name}]";

            $locked->update([
                'status' => 'escalated',
                'tier' => 2,
                'notes' => trim(($locked->notes ? $locked->notes.' ' : '').$noteAppend),
            ]);

            $this->recordAuditLog(
                toolName: 'reservation_escalate',
                actorType: 'user',
                actorId: $actor->id,
                tier: 2,
                inputSummary: ['booking_code' => $locked->booking_code],
                outputSummary: ['status' => 'escalated'],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return $locked->fresh(['table']);
        });
    }

    public function checkInReservation(Reservation $reservation, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $actor): Reservation {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $locked->update([
                'status' => 'completed',
                'checked_in_at' => now(),
            ]);

            $this->recordAuditLog(
                toolName: 'reservation_checkin',
                actorType: 'user',
                actorId: $actor->id,
                tier: 1,
                inputSummary: ['booking_code' => $locked->booking_code],
                outputSummary: ['checked_in_at' => $locked->checked_in_at?->toIso8601String()],
                status: 'success',
                executionMs: 12,
            );

            return $locked->fresh(['table']);
        });
    }

    private function acquireLockedAvailableTable(
        Carbon $startTime,
        Carbon $endTime,
        int $partySize,
        ?int $requestedTableId,
        ?string $preferredArea,
    ): ?CafeTable {
        if ($requestedTableId !== null) {
            $table = CafeTable::query()
                ->whereKey($requestedTableId)
                ->where('status', '!=', 'maintenance')
                ->where('capacity', '>=', $partySize)
                ->lockForUpdate()
                ->first();

            if (! $table) {
                return null;
            }

            $conflict = Reservation::query()
                ->where('table_id', $table->id)
                ->whereIn('status', ['pending_approval', 'confirmed'])
                ->where('start_time', '<', $endTime)
                ->where('end_time', '>', $startTime)
                ->lockForUpdate()
                ->exists();

            return $conflict ? null : $table;
        }

        $candidateQuery = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->where('capacity', '>=', $partySize)
            ->orderBy('capacity');

        if ($preferredArea !== null && $preferredArea !== '') {
            $candidateQuery->orderByRaw('CASE WHEN area = ? THEN 0 ELSE 1 END', [$preferredArea]);
        }

        $candidates = $candidateQuery->lockForUpdate()->get();

        foreach ($candidates as $table) {
            $conflict = Reservation::query()
                ->where('table_id', $table->id)
                ->whereIn('status', ['pending_approval', 'confirmed'])
                ->where('start_time', '<', $endTime)
                ->where('end_time', '>', $startTime)
                ->lockForUpdate()
                ->exists();

            if (! $conflict) {
                return $table;
            }
        }

        return null;
    }

    private function persistReservationAndProposal(
        array $data,
        CafeTable $table,
        array $routing,
        float $startedAt,
    ): Reservation {
        $bookingCode = $this->generateBookingCode();

        $reservation = Reservation::create([
            'booking_code' => $bookingCode,
            'user_id' => $data['user_id'] ?? null,
            'customer_name' => $data['customer_name'],
            'contact' => $data['contact'],
            'table_id' => $table->id,
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'party_size' => (int) $data['party_size'],
            'status' => $routing['status'],
            'tier' => $routing['tier'],
            'is_vip' => (bool) ($data['is_vip'] ?? false),
            'notes' => $data['notes'] ?? $routing['rule_label'],
            'preselected_menus' => $data['preselected_menus'] ?? null,
            'confirmation_channel' => $data['confirmation_channel'] ?? 'web',
        ]);

        $proposalStatus = $routing['status'] === 'confirmed'
            ? AgentActionProposal::STATUS_EXECUTED
            : AgentActionProposal::STATUS_PENDING_APPROVAL;

        $titlePrefix = match ($routing['status']) {
            'confirmed' => 'Konfirmasi Otomatis Reservasi',
            'escalated' => 'Eskalasi Reservasi VIP/Grup Besar',
            default => 'Persetujuan Reservasi Grup',
        };

        AgentActionProposal::create([
            'proposal_code' => 'PRP-'.now()->format('Ym').'-'.strtoupper(Str::random(4)),
            'proposal_type' => 'reservation',
            'tier' => $routing['tier'],
            'status' => $proposalStatus,
            'title' => "{$titlePrefix} {$bookingCode} ({$reservation->party_size} Orang)",
            'summary' => $routing['rule_label'].": Meja {$table->code} ({$table->name}) pada ".$reservation->start_time->format('d M Y H:i').' WIB.',
            'payload' => [
                'booking_code' => $bookingCode,
                'table_code' => $table->code,
                'party_size' => $reservation->party_size,
                'is_vip' => $reservation->is_vip,
                'auto_lock' => $routing['auto_lock'],
            ],
            'confidence_level' => 'high_confidence',
            'is_escalated_by_gate' => false,
            'ai_proposal_ref' => 'ai-rsv-'.strtolower($bookingCode),
            'executed_at' => $proposalStatus === AgentActionProposal::STATUS_EXECUTED ? now() : null,
            'latency_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
        ]);

        $this->recordAuditLog(
            toolName: 'reservation_booking_agent',
            actorType: 'agent',
            actorId: null,
            tier: $routing['tier'],
            inputSummary: [
                'party_size' => $reservation->party_size,
                'is_vip' => $reservation->is_vip,
                'start_time' => $reservation->start_time->toIso8601String(),
            ],
            outputSummary: [
                'booking_code' => $bookingCode,
                'table_code' => $table->code,
                'status' => $reservation->status,
                'auto_lock' => $routing['auto_lock'],
            ],
            status: 'success',
            executionMs: max(1, (int) round((microtime(true) - $startedAt) * 1000)),
        );

        return $reservation->load('table');
    }

    private function syncLinkedProposal(string $bookingCode, string $status, User $actor, ?string $rejectionReason = null): void
    {
        $proposal = AgentActionProposal::query()
            ->where('proposal_type', 'reservation')
            ->where('ai_proposal_ref', 'ai-rsv-'.strtolower($bookingCode))
            ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
            ->first();

        if (! $proposal) {
            return;
        }

        $proposal->update([
            'status' => $status,
            'decided_by' => $actor->id,
            'decided_at' => now(),
            'executed_at' => $status === AgentActionProposal::STATUS_EXECUTED ? now() : null,
            'rejection_reason' => $rejectionReason,
        ]);
    }

    private function generateBookingCode(): string
    {
        do {
            $code = 'RSV-'.strtoupper(Str::random(6));
        } while (Reservation::where('booking_code', $code)->exists());

        return $code;
    }

    private function recordAuditLog(
        string $toolName,
        string $actorType,
        ?int $actorId,
        int $tier,
        array $inputSummary,
        array $outputSummary,
        string $status,
        int $executionMs,
    ): void {
        AgentAuditLog::create([
            'tool_name' => $toolName,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'tier' => $tier,
            'input_summary' => $inputSummary,
            'output_summary' => $outputSummary,
            'status' => $status,
            'execution_ms' => $executionMs,
            'created_at' => now(),
        ]);
    }
}
