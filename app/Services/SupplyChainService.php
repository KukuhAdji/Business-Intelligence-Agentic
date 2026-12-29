<?php

namespace App\Services;

use App\Contracts\AiServiceInterface;
use App\Models\AgentAuditLog;
use App\Models\AppNotification;
use App\Models\Ingredient;
use App\Models\StockAlert;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierCommunication;
use App\Models\SupplierOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplyChainService
{
    public function __construct(
        private readonly AiServiceInterface $aiService,
    ) {}

    /**
     * Resolve active Owner contact number (from Owner's profile phone, falling back to config).
     *
     * @return array{name: string, phone: string, whatsapp_digits: string}
     */
    public function resolveOwnerContact(): array
    {
        $owner = User::query()
            ->where('role', User::ROLE_OWNER)
            ->orderBy('id')
            ->first(['name', 'phone']);

        $rawPhone = trim((string) ($owner?->phone ?: config('services.owner.whatsapp', '087855473436')));
        if ($rawPhone === '') {
            $rawPhone = '087855473436';
        }

        $digits = preg_replace('/\D+/', '', $rawPhone) ?: '087855473436';
        if (str_starts_with($digits, '0')) {
            $waDigits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '62')) {
            $waDigits = $digits;
        } else {
            $waDigits = '62'.$digits;
        }

        return [
            'name' => (string) ($owner?->name ?: 'Pemilik BRISE Coffee & Eatery Jember'),
            'phone' => $rawPhone,
            'whatsapp_digits' => $waDigits,
        ];
    }

    /**
     * Owner ACCs a stock alert / PO and instructs Agentic AI to compose & forward an AI-generated
     * email with a 1x24h confirmation button to the supplier.
     *
     * @return array<string, mixed>
     */
    public function dispatchOrder(SupplierOrder $order, User $owner, ?string $note = null): array
    {
        $startedAt = microtime(true);

        $freshOrder = $order->fresh();
        if ($freshOrder && in_array($freshOrder->status, [SupplierOrder::STATUS_DELIVERED, SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER], true)) {
            throw ValidationException::withMessages([
                'order' => "PO {$freshOrder->po_code} sudah berstatus {$freshOrder->status} sehingga tidak dapat dikirim ulang.",
            ]);
        }

        $order->update([
            'approved_by_owner' => $owner->id,
            'approved_at' => now(),
            'notes' => $note ?: $order->notes,
        ]);

        $response = $this->aiService->dispatchSupplierPo($order->id, $owner->id, $note);

        if (! ($response['ai_connected'] ?? false)) {
            return [
                'dispatched' => false,
                'email_sent' => false,
                'ai_generated' => false,
                'ai_connected' => false,
                'message' => 'Layanan AI FastAPI belum terhubung. Otorisasi Pemilik sudah disimpan, klik ACC ulang saat FastAPI aktif.',
            ];
        }

        $dispatched = (bool) ($response['dispatched'] ?? true);
        $emailSent = (bool) ($response['email_sent'] ?? $dispatched);
        $aiGenerated = (bool) ($response['ai_generated'] ?? false);

        AgentAuditLog::create([
            'tool_name' => 'owner_dispatch_supplier_po',
            'actor_type' => 'user',
            'actor_id' => $owner->id,
            'tier' => 3,
            'input_summary' => ['po_code' => $order->po_code, 'supplier_id' => $order->supplier_id],
            'output_summary' => [
                'status' => $order->fresh()->status,
                'dispatched' => $dispatched,
                'email_sent' => $emailSent,
                'ai_generated' => $aiGenerated,
                'email_subject' => $response['email_subject'] ?? null,
            ],
            'status' => $emailSent ? 'success' : 'partial',
            'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
            'created_at' => now(),
        ]);

        return [
            'dispatched' => $dispatched,
            'email_sent' => $emailSent,
            'ai_generated' => $aiGenerated,
            'ai_connected' => true,
            'message' => (string) ($response['message'] ?? "PO {$order->po_code} berhasil dikirim oleh Agentic AI ke mitra pemasok."),
            'response' => $response,
        ];
    }

    /**
     * Switch a SupplierOrder to a fallback supplier and dispatch immediately if requested.
     *
     * @return array<string, mixed>
     */
    public function switchSupplier(SupplierOrder $order, Supplier $fallbackSupplier, User $owner, bool $dispatchImmediately = true): array
    {
        $startedAt = microtime(true);

        if (! $fallbackSupplier->is_active) {
            throw ValidationException::withMessages([
                'supplier_id' => "Mitra pemasok {$fallbackSupplier->name} sedang tidak aktif.",
            ]);
        }

        DB::transaction(function () use ($order, $fallbackSupplier, $owner): void {
            $locked = SupplierOrder::query()->with('stockAlert')->lockForUpdate()->findOrFail($order->id);

            if ($locked->status === SupplierOrder::STATUS_DELIVERED) {
                throw ValidationException::withMessages([
                    'order' => "PO {$locked->po_code} sudah diterima sehingga pemasok tidak dapat dialihkan.",
                ]);
            }

            if ((int) $locked->supplier_id === (int) $fallbackSupplier->id) {
                throw ValidationException::withMessages([
                    'supplier_id' => 'Pilih mitra pemasok yang berbeda dari pemasok saat ini.',
                ]);
            }

            $locked->update([
                'supplier_id' => $fallbackSupplier->id,
                'status' => SupplierOrder::STATUS_DRAFT,
                'expected_delivery_date' => now()->addDays(max(1, (int) $fallbackSupplier->lead_time_days))->toDateString(),
                'approved_by_owner' => $owner->id,
                'approved_at' => now(),
                'confirmation_token_hash' => null,
                'confirmation_expires_at' => null,
                'supplier_response_note' => null,
                'supplier_responded_at' => null,
                'notes' => trim(($locked->notes ? $locked->notes.' | ' : '')."Dialihkan ke mitra cadangan {$fallbackSupplier->name} oleh {$owner->name}."),
            ]);

            if ($locked->stockAlert && $locked->stockAlert->status !== StockAlert::STATUS_RESOLVED) {
                $locked->stockAlert->update(['status' => StockAlert::STATUS_NOTIFIED_OWNER]);
            }
        });

        AgentAuditLog::create([
            'tool_name' => 'switch_fallback_supplier',
            'actor_type' => 'user',
            'actor_id' => $owner->id,
            'tier' => 3,
            'input_summary' => ['po_code' => $order->po_code, 'new_supplier' => $fallbackSupplier->code],
            'output_summary' => ['status' => 'switched'],
            'status' => 'success',
            'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
            'created_at' => now(),
        ]);

        if ($dispatchImmediately) {
            return $this->dispatchOrder($order->fresh(), $owner, "Pengalihan ke mitra cadangan {$fallbackSupplier->name}");
        }

        return [
            'dispatched' => false,
            'email_sent' => false,
            'ai_connected' => true,
            'message' => "PO {$order->po_code} berhasil dialihkan ke mitra cadangan {$fallbackSupplier->name}.",
        ];
    }

    /**
     * Record physical stock arrival from a confirmed SupplierOrder.
     */
    public function receiveOrder(SupplierOrder $order, User $actor): SupplierOrder
    {
        $startedAt = microtime(true);

        return DB::transaction(function () use ($order, $actor, $startedAt): SupplierOrder {
            /** @var SupplierOrder $locked */
            $locked = SupplierOrder::query()->with(['supplier', 'stockAlert'])->lockForUpdate()->findOrFail($order->id);

            if ($locked->status === SupplierOrder::STATUS_DELIVERED) {
                throw ValidationException::withMessages([
                    'order' => "PO {$locked->po_code} sudah pernah dicatat diterima.",
                ]);
            }

            if (! in_array($locked->status, [SupplierOrder::STATUS_SENT_BY_AI, SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER], true)) {
                throw ValidationException::withMessages([
                    'order' => "PO {$locked->po_code} belum dikirim atau sedang tidak aktif sehingga belum dapat dicatat diterima.",
                ]);
            }

            foreach (($locked->items ?? []) as $item) {
                $sku = (string) ($item['ingredient_sku'] ?? '');
                $qty = (float) ($item['quantity'] ?? 0);
                if ($sku === '' || $qty <= 0) {
                    continue;
                }

                $ingredient = Ingredient::query()->where('sku', $sku)->lockForUpdate()->first();
                if (! $ingredient) {
                    continue;
                }

                $newStock = round((float) $ingredient->current_stock + $qty, 3);
                $ingredient->update(['current_stock' => $newStock]);

                StockMovement::create([
                    'ingredient_id' => $ingredient->id,
                    'movement_type' => 'po_receive',
                    'quantity_delta' => $qty,
                    'stock_after' => $newStock,
                    'reference_type' => 'supplier_order',
                    'reference_id' => $locked->id,
                    'notes' => "Penerimaan barang {$locked->po_code} dari {$locked->supplier?->name}",
                    'occurred_at' => now(),
                    'created_by' => $actor->id,
                ]);
            }

            $locked->update([
                'status' => SupplierOrder::STATUS_DELIVERED,
                'delivered_at' => now(),
            ]);

            if ($locked->stockAlert) {
                $locked->stockAlert->update([
                    'status' => StockAlert::STATUS_RESOLVED,
                ]);
            }

            AppNotification::create([
                'recipient_id' => null,
                'role_target' => User::ROLE_OWNER,
                'type' => 'po_delivered',
                'title' => "Barang PO {$locked->po_code} Telah Diterima",
                'body' => "{$actor->name} mengonfirmasi penerimaan pasokan dari {$locked->supplier?->name}. Stok gudang otomatis bertambah.",
                'action_url' => route('owner.stock-alerts.index', ['selected' => $locked->stock_alert_id]),
                'payload' => ['po_code' => $locked->po_code, 'supplier' => $locked->supplier?->name],
            ]);

            AgentAuditLog::create([
                'tool_name' => 'po_receive_goods',
                'actor_type' => 'user',
                'actor_id' => $actor->id,
                'tier' => 2,
                'input_summary' => ['po_code' => $locked->po_code],
                'output_summary' => ['status' => SupplierOrder::STATUS_DELIVERED],
                'status' => 'success',
                'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
                'created_at' => now(),
            ]);

            return $locked->fresh(['supplier', 'stockAlert']);
        });
    }

    /**
     * 1-click supplier email confirmation (GET /mitra/konfirmasi/{token}) valid for 1x24 hours.
     * Immediately confirms the PO and asks Agentic AI (outside the DB transaction) to post an
     * executive confirmation update on the Owner's workspace.
     *
     * @return array{state: string, order: ?SupplierOrder, owner_contact: array{name: string, phone: string, whatsapp_digits: string}}
     */
    public function confirmByEmailToken(string $plainToken): array
    {
        $ownerContact = $this->resolveOwnerContact();
        $tokenHash = hash('sha256', $plainToken);

        $txResult = DB::transaction(function () use ($tokenHash): array {
            /** @var SupplierOrder|null $order */
            $order = SupplierOrder::query()
                ->with(['supplier', 'stockAlert.ingredient'])
                ->where('confirmation_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return ['state' => 'invalid', 'order' => null, 'should_notify' => false];
            }

            if (in_array($order->status, [SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER, SupplierOrder::STATUS_DELIVERED], true)) {
                return ['state' => 'already_confirmed', 'order' => $order, 'should_notify' => false];
            }

            if ($order->status === SupplierOrder::STATUS_REJECTED_BY_SUPPLIER) {
                return ['state' => 'rejected', 'order' => $order, 'should_notify' => false];
            }

            if (
                $order->status === SupplierOrder::STATUS_EXPIRED_UNCONFIRMED
                || ($order->confirmation_expires_at && $order->confirmation_expires_at->isPast())
            ) {
                $order->update(['status' => SupplierOrder::STATUS_EXPIRED_UNCONFIRMED]);
                if ($order->stockAlert && $order->stockAlert->status === StockAlert::STATUS_PO_DISPATCHED) {
                    $order->stockAlert->update(['status' => StockAlert::STATUS_NOTIFIED_OWNER]);
                }

                return ['state' => 'expired', 'order' => $order->fresh(['supplier', 'stockAlert.ingredient']), 'should_notify' => false];
            }

            $confirmNote = 'Supplier telah mengonfirmasi (ACC) permintaan stok melalui tombol email 1x24 jam dan siap memproses pesanan.';

            $order->update([
                'status' => SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER,
                'supplier_response_note' => $confirmNote,
                'supplier_responded_at' => now(),
            ]);

            if ($order->stockAlert) {
                $order->stockAlert->update([
                    'status' => StockAlert::STATUS_CONFIRMED_BY_SUPPLIER,
                ]);
            }

            SupplierCommunication::create([
                'supplier_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'channel' => 'email_confirm',
                'direction' => 'inbound_supplier',
                'recipient' => 'BRISE Agentic AI',
                'message_body' => 'ACC 1x24 JAM: '.$confirmNote,
                'delivery_status' => 'received',
                'idempotency_key' => 'sup-acc-'.$order->po_code.'-'.Str::random(8),
                'sent_at' => now(),
            ]);

            AgentAuditLog::create([
                'tool_name' => 'supplier_email_acc_confirmation',
                'actor_type' => 'agent',
                'actor_id' => null,
                'tier' => 1,
                'input_summary' => [
                    'po_code' => $order->po_code,
                    'supplier' => $order->supplier?->code,
                    'supplier_email' => $order->supplier?->email,
                ],
                'output_summary' => ['status' => SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER],
                'status' => 'success',
                'execution_ms' => 30,
                'created_at' => now(),
            ]);

            return [
                'state' => 'confirmed',
                'order' => $order,
                'should_notify' => true,
            ];
        });

        if ($txResult['should_notify'] && $txResult['order'] instanceof SupplierOrder) {
            $this->notifyOwnerAndManagerOfSupplierAcc($txResult['order']);
        }

        return [
            'state' => $txResult['state'],
            'order' => $txResult['order'],
            'owner_contact' => $ownerContact,
        ];
    }

    /**
     * Process optional coordination note or stock rejection submitted from the supplier confirmation page.
     */
    public function handleSupplierConfirmation(string $plainToken, string $decision, ?string $note = null): SupplierOrder
    {
        $tokenHash = hash('sha256', $plainToken);

        $txResult = DB::transaction(function () use ($tokenHash, $decision, $note): array {
            /** @var SupplierOrder|null $order */
            $order = SupplierOrder::query()
                ->with(['supplier', 'stockAlert.ingredient'])
                ->where('confirmation_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                throw ValidationException::withMessages([
                    'token' => 'Tautan konfirmasi PO tidak ditemukan atau tidak valid.',
                ]);
            }

            if ($order->status === SupplierOrder::STATUS_DELIVERED) {
                throw ValidationException::withMessages([
                    'token' => "PO {$order->po_code} sudah diterima di gudang BRISE sehingga statusnya tidak dapat diubah lagi.",
                ]);
            }

            if (
                $order->status !== SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER
                && $order->confirmation_expires_at
                && $order->confirmation_expires_at->isPast()
            ) {
                throw ValidationException::withMessages([
                    'token' => 'Tautan konfirmasi PO telah kedaluwarsa (melewati 1x24 jam).',
                ]);
            }

            $wasAlreadyConfirmed = $order->status === SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER;

            $newStatus = $decision === 'confirm'
                ? SupplierOrder::STATUS_CONFIRMED_BY_SUPPLIER
                : SupplierOrder::STATUS_REJECTED_BY_SUPPLIER;

            $cleanNote = trim(strip_tags((string) $note));
            if ($cleanNote === '') {
                $cleanNote = $decision === 'confirm'
                    ? 'Mitra menyanggupi pengiriman sesuai jadwal target.'
                    : 'Mitra melaporkan kendala stok / tidak dapat memenuhi pesanan.';
            }

            $order->update([
                'status' => $newStatus,
                'supplier_response_note' => $cleanNote,
                'supplier_responded_at' => now(),
            ]);

            if ($order->stockAlert) {
                if ($decision === 'confirm') {
                    $order->stockAlert->update(['status' => StockAlert::STATUS_CONFIRMED_BY_SUPPLIER]);
                } else {
                    $order->stockAlert->update(['status' => StockAlert::STATUS_NOTIFIED_OWNER]);
                }
            }

            SupplierCommunication::create([
                'supplier_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'channel' => 'webhook',
                'direction' => 'inbound_supplier',
                'recipient' => 'BRISE Agentic AI',
                'message_body' => strtoupper($decision).': '.$cleanNote,
                'delivery_status' => 'received',
                'idempotency_key' => 'sup-resp-'.$order->po_code.'-'.Str::random(8),
                'sent_at' => now(),
            ]);

            AgentAuditLog::create([
                'tool_name' => 'supplier_webhook_confirmation',
                'actor_type' => 'agent',
                'actor_id' => null,
                'tier' => 1,
                'input_summary' => ['po_code' => $order->po_code, 'supplier' => $order->supplier?->code, 'decision' => $decision],
                'output_summary' => ['status' => $newStatus, 'note' => $cleanNote],
                'status' => 'success',
                'execution_ms' => 45,
                'created_at' => now(),
            ]);

            return [
                'order' => $order->fresh(['supplier', 'stockAlert.ingredient']),
                'clean_note' => $cleanNote,
                'was_already_confirmed' => $wasAlreadyConfirmed,
            ];
        });

        /** @var SupplierOrder $updatedOrder */
        $updatedOrder = $txResult['order'];
        $cleanNote = (string) $txResult['clean_note'];

        if ($decision === 'confirm') {
            if (! $txResult['was_already_confirmed'] || $note) {
                $this->notifyOwnerAndManagerOfSupplierAcc($updatedOrder, $cleanNote);
            }
        } else {
            $notifTitle = "Mitra Menolak / Stok Kosong pada PO {$updatedOrder->po_code}";
            $notifBody = "{$updatedOrder->supplier?->name}: {$cleanNote}";
            foreach ([User::ROLE_OWNER, User::ROLE_MANAGER] as $roleTarget) {
                AppNotification::create([
                    'recipient_id' => null,
                    'role_target' => $roleTarget,
                    'type' => 'supplier_rejected',
                    'title' => $notifTitle,
                    'body' => $notifBody,
                    'action_url' => $roleTarget === User::ROLE_OWNER
                        ? route('owner.stock-alerts.index', ['selected' => $updatedOrder->stock_alert_id])
                        : route('manager.suppliers.index'),
                    'payload' => ['po_code' => $updatedOrder->po_code, 'decision' => $decision],
                ]);
            }
        }

        return $updatedOrder;
    }

    /**
     * Mark supplier POs unconfirmed past 1x24h as expired_unconfirmed and reopen Owner stock alerts.
     */
    public function expireOverdueSupplierOrders(): int
    {
        $overdue = SupplierOrder::query()
            ->with(['supplier', 'stockAlert'])
            ->where('status', SupplierOrder::STATUS_SENT_BY_AI)
            ->whereNotNull('confirmation_expires_at')
            ->where('confirmation_expires_at', '<=', now())
            ->get();

        if ($overdue->isEmpty()) {
            return 0;
        }

        $count = 0;
        foreach ($overdue as $order) {
            $expired = DB::transaction(function () use ($order): bool {
                $locked = SupplierOrder::query()->lockForUpdate()->find($order->id);
                if (! $locked || $locked->status !== SupplierOrder::STATUS_SENT_BY_AI) {
                    return false;
                }
                if (! $locked->confirmation_expires_at || ! $locked->confirmation_expires_at->isPast()) {
                    return false;
                }

                $locked->update(['status' => SupplierOrder::STATUS_EXPIRED_UNCONFIRMED]);

                if ($locked->stockAlert && $locked->stockAlert->status === StockAlert::STATUS_PO_DISPATCHED) {
                    $locked->stockAlert->update(['status' => StockAlert::STATUS_NOTIFIED_OWNER]);
                }

                AppNotification::create([
                    'recipient_id' => null,
                    'role_target' => User::ROLE_OWNER,
                    'type' => 'supplier_po_expired',
                    'title' => "Konfirmasi Supplier Kedaluwarsa (1x24 Jam): {$locked->po_code}",
                    'body' => "{$locked->supplier?->name} tidak menekan konfirmasi email dalam batas waktu 1x24 jam. Alert stok dibuka kembali agar Anda dapat mengirim ulang atau mengalihkan ke supplier cadangan.",
                    'action_url' => route('owner.stock-alerts.index', ['selected' => $locked->stock_alert_id]),
                    'payload' => ['po_code' => $locked->po_code, 'stock_alert_id' => $locked->stock_alert_id],
                ]);

                AgentAuditLog::create([
                    'tool_name' => 'agentic_expire_unconfirmed_supplier_po',
                    'actor_type' => 'agent',
                    'actor_id' => null,
                    'tier' => 2,
                    'input_summary' => ['po_code' => $locked->po_code, 'supplier' => $locked->supplier?->code],
                    'output_summary' => ['status' => SupplierOrder::STATUS_EXPIRED_UNCONFIRMED, 'reason' => 'Tidak dikonfirmasi dalam 1x24 jam'],
                    'status' => 'success',
                    'execution_ms' => 20,
                    'created_at' => now(),
                ]);

                return true;
            });

            if ($expired) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Ask FastAPI Agentic AI to compose the Owner status message after supplier ACCs,
     * then deliver it onto the Owner workspace & notification center.
     */
    private function notifyOwnerAndManagerOfSupplierAcc(SupplierOrder $order, ?string $supplierNote = null): void
    {
        $order->loadMissing(['supplier', 'stockAlert']);

        $supplierName = (string) ($order->supplier?->name ?? 'Mitra Pemasok');
        $supplierEmail = (string) ($order->supplier?->email ?? '-');
        $deliveryDate = $order->expected_delivery_date?->translatedFormat('d M Y') ?? '-';
        $itemsSummary = collect($order->items ?? [])
            ->map(fn (array $it): string => ($it['ingredient_name'] ?? $it['ingredient_sku'] ?? 'Bahan').' '.number_format((float) ($it['quantity'] ?? 0), 0, ',', '.').' '.($it['unit'] ?? ''))
            ->implode(', ');

        $aiResult = $this->aiService->composeSupplierConfirmedOwnerMessage($order->id, $supplierNote, [
            'po_code' => $order->po_code,
            'stock_alert_id' => $order->stock_alert_id,
            'supplier_name' => $supplierName,
            'supplier_email' => $supplierEmail,
            'items_summary' => $itemsSummary,
            'expected_delivery_date' => $deliveryDate,
        ]);

        $aiGenerated = (bool) ($aiResult['ai_generated'] ?? false);
        $aiModel = (string) ($aiResult['ai_model'] ?? 'BRISE Supply Chain Agent');
        $title = trim((string) ($aiResult['title'] ?? '')) ?: "Pesan Agentic AI: {$supplierName} Sudah ACC PO {$order->po_code}";
        $body = trim((string) ($aiResult['message'] ?? ''));

        if ($body === '') {
            $body = "{$supplierName} sudah ACC untuk memproses permintaan stok {$order->po_code} ({$itemsSummary}) dengan target kirim {$deliveryDate}, dan akan dihubungi melalui email ({$supplierEmail}) kembali apabila dibutuhkan.";
        }

        $ownerPayload = [
            'po_code' => $order->po_code,
            'stock_alert_id' => $order->stock_alert_id,
            'supplier_name' => $supplierName,
            'supplier_email' => $supplierEmail,
            'items_summary' => $itemsSummary,
            'expected_delivery_date' => $deliveryDate,
            'decision' => 'confirm',
            'ai_generated' => $aiGenerated,
            'ai_model' => $aiModel,
            'confirmed_at' => now()->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i').' WIB',
        ];

        $nowTs = now();
        AppNotification::insert([
            [
                'recipient_id' => null,
                'role_target' => User::ROLE_OWNER,
                'type' => 'supplier_confirmed',
                'title' => $title,
                'body' => $body,
                'action_url' => route('owner.stock-alerts.index', ['selected' => $order->stock_alert_id]),
                'payload' => json_encode($ownerPayload, JSON_UNESCAPED_UNICODE),
                'created_at' => $nowTs,
                'updated_at' => $nowTs,
            ],
            [
                'recipient_id' => null,
                'role_target' => User::ROLE_MANAGER,
                'type' => 'supplier_confirmed',
                'title' => "Mitra ACC Permintaan Stok {$order->po_code}",
                'body' => "{$supplierName} telah mengonfirmasi siap memproses {$order->po_code} ({$itemsSummary}) untuk jadwal kirim {$deliveryDate}.",
                'action_url' => route('manager.suppliers.index'),
                'payload' => json_encode($ownerPayload, JSON_UNESCAPED_UNICODE),
                'created_at' => $nowTs,
                'updated_at' => $nowTs,
            ],
        ]);
    }
}
