<?php

namespace App\Services;

use App\Models\AgentActionProposal;
use App\Models\AgentAuditLog;
use App\Models\AgentMemory;
use App\Models\AppNotification;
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
    public const CONFIRMATION_TTL_MINUTES = 10;

    public function __construct(
        private readonly AgenticEmailService $emailService,
    ) {}

    /**
     * Permanently delete all unconfirmed bookings whose 10-minute email confirmation window has expired.
     */
    public function purgeExpiredUnconfirmedBookings(): int
    {
        $expired = Reservation::query()
            ->where('status', Reservation::STATUS_AWAITING_CONFIRMATION)
            ->whereNotNull('confirmation_expires_at')
            ->where('confirmation_expires_at', '<=', now())
            ->get();

        if ($expired->isEmpty()) {
            return 0;
        }

        $deletedCount = 0;

        foreach ($expired as $item) {
            DB::transaction(function () use ($item, &$deletedCount): void {
                $locked = Reservation::query()
                    ->whereKey($item->id)
                    ->where('status', Reservation::STATUS_AWAITING_CONFIRMATION)
                    ->whereNotNull('confirmation_expires_at')
                    ->where('confirmation_expires_at', '<=', now())
                    ->lockForUpdate()
                    ->first();

                if (! $locked) {
                    return;
                }

                $bookingCode = $locked->booking_code;
                $customerEmail = $locked->customer_email;
                $tableId = $locked->table_id;
                $expiredAt = $locked->confirmation_expires_at?->toIso8601String();

                AgentActionProposal::query()
                    ->where('proposal_type', 'reservation')
                    ->where('ai_proposal_ref', 'ai-rsv-'.strtolower($bookingCode))
                    ->where('status', AgentActionProposal::STATUS_PENDING_APPROVAL)
                    ->update([
                        'status' => AgentActionProposal::STATUS_REJECTED,
                        'rejection_reason' => 'Dihapus otomatis oleh AI Agentic karena melewati batas konfirmasi email 10 menit.',
                        'decided_at' => now(),
                    ]);

                $locked->delete();
                $deletedCount++;

                $this->recordAuditLog(
                    toolName: 'agentic_auto_delete_expired_booking',
                    actorType: 'agent',
                    actorId: null,
                    tier: 1,
                    inputSummary: [
                        'booking_code' => $bookingCode,
                        'customer_email' => $customerEmail,
                        'table_id' => $tableId,
                        'expired_at' => $expiredAt,
                    ],
                    outputSummary: [
                        'deleted' => true,
                        'reason' => 'Tidak dikonfirmasi melalui email dalam batas waktu 10 menit.',
                    ],
                    status: 'success',
                    executionMs: 10,
                );
            });
        }

        return $deletedCount;
    }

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
        $this->purgeExpiredUnconfirmedBookings();

        $busyTableIds = Reservation::query()
            ->whereIn('status', Reservation::ACTIVE_LOCK_STATUSES)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->pluck('table_id');

        $query = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->where('capacity', '>=', $partySize)
            ->whereNotIn('id', $busyTableIds);

        if ($preferredArea !== null && $preferredArea !== '') {
            $query->orderByRaw('CASE WHEN area = ? THEN 0 ELSE 1 END', [$preferredArea]);
        }

        return $query->orderBy('capacity')->get(['id', 'code', 'name', 'capacity', 'area', 'status']);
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
                    'label' => $candidateStart->translatedFormat('d M Y, H:i').'-'.$candidateEnd->format('H:i').' WIB',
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
     * All available room bookings are immediately recorded by AI Agentic without Manager/Owner approval,
     * requiring visitor email confirmation within 10 minutes.
     *
     * @return array{status: string, tier: int, auto_lock: bool, rule_label: string}
     */
    public function determineRouting(int $partySize, bool $isVip): array
    {
        return [
            'status' => Reservation::STATUS_AWAITING_CONFIRMATION,
            'tier' => 1,
            'auto_lock' => true,
            'rule_label' => 'Dicatat Otomatis AI Agentic (Konfirmasi Email 10 Menit)',
        ];
    }

    /**
     * Create a reservation with DB::transaction() + lockForUpdate() anti double-booking,
     * then immediately send SMTP confirmation email (10-minute deadline) outside the transaction.
     *
     * @param  array{
     *     customer_name: string,
     *     customer_email: string,
     *     contact?: string|null,
     *     start_time: Carbon,
     *     end_time: Carbon,
     *     party_size: int,
     *     is_vip?: bool,
     *     table_id?: int|null,
     *     preferred_area?: string|null,
     *     notes?: string|null,
     *     preselected_menus?: array<int, array<string, mixed>>|null
     * }  $data
     * @return array{
     *     success: bool,
     *     conflict: bool,
     *     reservation: ?Reservation,
     *     routing: array<string, mixed>,
     *     alternatives: array<int, array<string, mixed>>,
     *     email_sent: bool,
     *     email_error: ?string,
     *     message: string
     * }
     */
    public function createBooking(array $data): array
    {
        $startedAt = microtime(true);
        $this->purgeExpiredUnconfirmedBookings();

        $partySize = (int) $data['party_size'];
        $isVip = (bool) ($data['is_vip'] ?? false);
        $startTime = $data['start_time'];
        $endTime = $data['end_time'];
        $preferredArea = $data['preferred_area'] ?? ($isVip ? 'meeting_corner' : null);
        $requestedTableId = isset($data['table_id']) ? (int) $data['table_id'] : null;

        $routing = $this->determineRouting($partySize, $isVip);
        $plainToken = Str::random(48);
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = now()->addMinutes(self::CONFIRMATION_TTL_MINUTES);

        try {
            $txResult = DB::transaction(function () use (
                $data,
                $partySize,
                $startTime,
                $endTime,
                $preferredArea,
                $requestedTableId,
                $routing,
                $tokenHash,
                $expiresAt,
                $startedAt,
            ): array {
                $lockedTable = $this->acquireLockedAvailableTable(
                    startTime: $startTime,
                    endTime: $endTime,
                    partySize: $partySize,
                    requestedTableId: $requestedTableId,
                    preferredArea: $preferredArea,
                );

                if (! $lockedTable) {
                    return [
                        'success' => false,
                        'conflict' => true,
                        'reservation' => null,
                        'routing' => $routing,
                        'alternatives' => [],
                        'message' => 'Maaf, tidak ada ruangan tersedia yang memenuhi kapasitas dan jam tersebut. Silakan pilih jadwal alternatif atau sesuaikan kapasitas.',
                    ];
                }

                $reservation = $this->persistReservationAndProposal(
                    data: $data,
                    table: $lockedTable,
                    routing: $routing,
                    tokenHash: $tokenHash,
                    expiresAt: $expiresAt,
                    startedAt: $startedAt,
                );

                return [
                    'success' => true,
                    'conflict' => false,
                    'reservation' => $reservation,
                    'routing' => $routing,
                    'alternatives' => [],
                    'message' => '',
                ];
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01') {
                $durationMinutes = max(60, (int) $startTime->diffInMinutes($endTime));

                return [
                    'success' => false,
                    'conflict' => true,
                    'reservation' => null,
                    'routing' => $routing,
                    'alternatives' => $this->suggestAlternativeSlots($startTime, $durationMinutes, $partySize, $preferredArea),
                    'email_sent' => false,
                    'email_error' => null,
                    'message' => 'Slot meja baru saja dipesan tamu lain. Silakan pilih slot alternatif yang tersedia.',
                ];
            }

            throw $e;
        }

        if (! $txResult['success'] || ! $txResult['reservation']) {
            $durationMinutes = max(60, (int) $startTime->diffInMinutes($endTime));
            $alternatives = $txResult['conflict']
                ? $this->suggestAlternativeSlots($startTime, $durationMinutes, $partySize, $preferredArea)
                : [];

            return array_merge($txResult, [
                'alternatives' => $alternatives,
                'email_sent' => false,
                'email_error' => null,
            ]);
        }

        /** @var Reservation $reservation */
        $reservation = $txResult['reservation'];

        // Send SMTP email outside the database transaction to avoid holding table locks.
        $emailResult = $this->emailService->sendBookingConfirmation($reservation, $plainToken);
        $deadlineStr = $reservation->confirmation_expires_at
            ?->timezone(config('app.timezone', 'Asia/Jakarta'))
            ->format('H:i').' WIB';

        $msg = $emailResult['sent']
            ? "Booking {$reservation->booking_code} ({$reservation->table?->name}) berhasil dicatat. Email berisi kode booking dan tombol konfirmasi telah dikirim ke {$reservation->customer_email}. Segera konfirmasi dalam 10 menit (sebelum {$deadlineStr}) atau pemesanan dihapus otomatis oleh sistem."
            : "Booking {$reservation->booking_code} ({$reservation->table?->name}) telah dicatat dengan batas konfirmasi 10 menit (sebelum {$deadlineStr}), namun pengiriman email SMTP ke {$reservation->customer_email} mengalami kendala teknis. Periksa pengaturan SMTP atau hubungi staf BRISE.";

        return [
            'success' => true,
            'conflict' => false,
            'reservation' => $reservation->fresh(['table']),
            'routing' => $routing,
            'alternatives' => [],
            'email_sent' => $emailResult['sent'],
            'email_error' => $emailResult['error'],
            'message' => $msg,
        ];
    }

    /**
     * Confirm a reservation via 1-click email confirmation token within the 10-minute window.
     *
     * @return array{state: 'confirmed'|'already_confirmed'|'cancelled'|'expired', reservation: ?Reservation}
     */
    public function confirmByEmailToken(string $plainToken): array
    {
        $this->purgeExpiredUnconfirmedBookings();

        $tokenHash = hash('sha256', trim($plainToken));

        return DB::transaction(function () use ($tokenHash): array {
            $reservation = Reservation::query()
                ->with('table')
                ->where('confirmation_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $reservation) {
                return [
                    'state' => 'expired',
                    'reservation' => null,
                ];
            }

            if ($reservation->status === Reservation::STATUS_CANCELLED) {
                return [
                    'state' => 'cancelled',
                    'reservation' => $reservation,
                ];
            }

            if (in_array($reservation->status, [Reservation::STATUS_CONFIRMED, Reservation::STATUS_COMPLETED], true)) {
                return [
                    'state' => 'already_confirmed',
                    'reservation' => $reservation,
                ];
            }

            if ($reservation->confirmation_expires_at && $reservation->confirmation_expires_at->isPast()) {
                $bookingCode = $reservation->booking_code;
                $customerEmail = $reservation->customer_email;
                $reservation->delete();

                $this->recordAuditLog(
                    toolName: 'agentic_auto_delete_expired_booking',
                    actorType: 'agent',
                    actorId: null,
                    tier: 1,
                    inputSummary: ['booking_code' => $bookingCode, 'customer_email' => $customerEmail],
                    outputSummary: ['deleted' => true, 'reason' => 'Tautan konfirmasi diakses melewati batas 10 menit.'],
                    status: 'success',
                    executionMs: 10,
                );

                return [
                    'state' => 'expired',
                    'reservation' => null,
                ];
            }

            $reservation->update([
                'status' => Reservation::STATUS_CONFIRMED,
                'confirmed_at' => now(),
            ]);

            foreach ([User::ROLE_MANAGER, User::ROLE_OWNER] as $roleTarget) {
                AppNotification::create([
                    'recipient_id' => null,
                    'role_target' => $roleTarget,
                    'type' => 'booking_confirmed',
                    'title' => "Reservasi Dikonfirmasi Tamu: {$reservation->booking_code}",
                    'body' => "{$reservation->customer_name} ({$reservation->party_size} org) telah mengonfirmasi reservasi ruang {$reservation->table?->code} melalui email.",
                    'action_url' => '/manager/operasional-ruang',
                    'payload' => ['booking_code' => $reservation->booking_code],
                ]);
            }

            $this->recordAuditLog(
                toolName: 'booking_email_confirmed',
                actorType: 'agent',
                actorId: null,
                tier: 1,
                inputSummary: ['booking_code' => $reservation->booking_code, 'customer_email' => $reservation->customer_email],
                outputSummary: ['status' => Reservation::STATUS_CONFIRMED],
                status: 'success',
                executionMs: 15,
            );

            return [
                'state' => 'confirmed',
                'reservation' => $reservation->fresh(['table']),
            ];
        });
    }

    /**
     * Confirm a pending/escalated reservation manually by staff.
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
                ->whereIn('status', Reservation::ACTIVE_LOCK_STATUSES)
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
                'status' => Reservation::STATUS_CONFIRMED,
                'confirmed_at' => $locked->confirmed_at ?? now(),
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
                outputSummary: ['status' => Reservation::STATUS_CONFIRMED],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return $locked->fresh(['table']);
        });
    }

    /**
     * Cancel a reservation (Manager or Owner) and send cancellation notification email.
     */
    public function rejectReservation(Reservation $reservation, User $actor, string $reason): Reservation
    {
        $startedAt = microtime(true);

        $cancelled = DB::transaction(function () use ($reservation, $actor, $reason, $startedAt): Reservation {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $noteAppend = '[Dibatalkan oleh '.$actor->name.': '.$reason.']';

            $locked->update([
                'status' => Reservation::STATUS_CANCELLED,
                'notes' => trim(($locked->notes ? $locked->notes.' ' : '').$noteAppend),
            ]);

            $this->syncLinkedProposal($locked->booking_code, AgentActionProposal::STATUS_REJECTED, $actor, $reason);

            AgentMemory::create([
                'category' => 'rejection_reason',
                'reference_type' => 'reservation',
                'reference_id' => $locked->id,
                'content' => "Reservasi {$locked->booking_code} ({$locked->party_size} org) dibatalkan: {$reason}",
                'created_by' => $actor->id,
            ]);

            $this->recordAuditLog(
                toolName: 'reservation_cancel',
                actorType: 'user',
                actorId: $actor->id,
                tier: $locked->tier,
                inputSummary: ['booking_code' => $locked->booking_code, 'actor_role' => $actor->role],
                outputSummary: ['status' => Reservation::STATUS_CANCELLED, 'reason' => $reason],
                status: 'success',
                executionMs: (int) round((microtime(true) - $startedAt) * 1000),
            );

            return $locked->fresh(['table']);
        });

        if (filled($cancelled->customer_email)) {
            $this->emailService->sendBookingCancelled($cancelled, $reason);
        }

        return $cancelled;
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
                'status' => Reservation::STATUS_ESCALATED,
                'tier' => 2,
                'notes' => trim(($locked->notes ? $locked->notes.' ' : '').$noteAppend),
            ]);

            $this->recordAuditLog(
                toolName: 'reservation_escalate',
                actorType: 'user',
                actorId: $actor->id,
                tier: 2,
                inputSummary: ['booking_code' => $locked->booking_code],
                outputSummary: ['status' => Reservation::STATUS_ESCALATED],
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
                'status' => Reservation::STATUS_COMPLETED,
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
                ->whereIn('status', Reservation::ACTIVE_LOCK_STATUSES)
                ->where('start_time', '<', $endTime)
                ->where('end_time', '>', $startTime)
                ->lockForUpdate()
                ->exists();

            return $conflict ? null : $table;
        }

        $candidateQuery = CafeTable::query()
            ->where('status', '!=', 'maintenance')
            ->where('capacity', '>=', $partySize);

        if ($preferredArea !== null && $preferredArea !== '') {
            $candidateQuery->orderByRaw('CASE WHEN area = ? THEN 0 ELSE 1 END', [$preferredArea]);
        }

        $candidates = $candidateQuery->orderBy('capacity')->lockForUpdate()->get();

        foreach ($candidates as $table) {
            $conflict = Reservation::query()
                ->where('table_id', $table->id)
                ->whereIn('status', Reservation::ACTIVE_LOCK_STATUSES)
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
        string $tokenHash,
        Carbon $expiresAt,
        float $startedAt,
    ): Reservation {
        $bookingCode = $this->generateBookingCode();
        $customerEmail = strtolower(trim((string) ($data['customer_email'] ?? '')));
        $contact = trim((string) ($data['contact'] ?? '')) ?: $customerEmail;

        $reservation = Reservation::create([
            'booking_code' => $bookingCode,
            'user_id' => null,
            'customer_name' => $data['customer_name'],
            'contact' => $contact,
            'customer_email' => $customerEmail !== '' ? $customerEmail : null,
            'table_id' => $table->id,
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'party_size' => (int) $data['party_size'],
            'status' => Reservation::STATUS_AWAITING_CONFIRMATION,
            'tier' => 1,
            'is_vip' => (bool) ($data['is_vip'] ?? false),
            'notes' => $data['notes'] ?? $routing['rule_label'],
            'preselected_menus' => $data['preselected_menus'] ?? null,
            'confirmation_channel' => 'email_smtp',
            'confirmation_token_hash' => $tokenHash,
            'confirmation_expires_at' => $expiresAt,
        ]);

        foreach ([User::ROLE_MANAGER, User::ROLE_OWNER] as $roleTarget) {
            AppNotification::create([
                'recipient_id' => null,
                'role_target' => $roleTarget,
                'type' => 'booking_new',
                'title' => "Booking Baru {$bookingCode}: {$reservation->customer_name}",
                'body' => "{$reservation->party_size} org di {$table->code} ({$reservation->start_time->translatedFormat('d M Y, H:i')} WIB). Menunggu konfirmasi email 10 menit (dapat dibatalkan kapan saja).",
                'action_url' => '/manager/operasional-ruang',
                'payload' => ['booking_code' => $bookingCode, 'customer_email' => $customerEmail],
            ]);
        }

        $this->recordAuditLog(
            toolName: 'reservation_booking_agent',
            actorType: 'agent',
            actorId: null,
            tier: 1,
            inputSummary: [
                'party_size' => $reservation->party_size,
                'is_vip' => $reservation->is_vip,
                'customer_email' => $customerEmail,
                'start_time' => $reservation->start_time->toIso8601String(),
            ],
            outputSummary: [
                'booking_code' => $bookingCode,
                'table_code' => $table->code,
                'status' => $reservation->status,
                'confirmation_expires_at' => $expiresAt->toIso8601String(),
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
