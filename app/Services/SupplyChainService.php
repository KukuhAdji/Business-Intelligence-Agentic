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
     * Dispatch a SupplierOrder via Python FastAPI Supply Chain Agent (generates PDF + contacts supplier).
     *
     * @return array<string, mixed>
     */
    public function dispatchOrder(SupplierOrder $order, User $owner, ?string $note = null): array
    {
        $startedAt = microtime(true);

        $order->update([
            'approved_by_owner' => $owner->id,
            'approved_at' => now(),
            'notes' => $note ?: $order->notes,
        ]);

        $response = $this->aiService->dispatchSupplierPo($order->id, $owner->id, $note);

        if (! ($response['ai_connected'] ?? false)) {
            return [
                'dispatched' => false,
                'ai_connected' => false,
                'message' => 'Layanan AI FastAPI belum terhubung. Otorisasi Pemilik sudah disimpan, klik kirim ulang saat FastAPI aktif.',
            ];
        }

        AgentAuditLog::create([
            'tool_name' => 'owner_dispatch_supplier_po',
            'actor_type' => 'user',
            'actor_id' => $owner->id,
            'tier' => 3,
            'input_summary' => ['po_code' => $order->po_code, 'supplier_id' => $order->supplier_id],
            'output_summary' => [
                'status' => $order->fresh()->status,
                'dispatched' => (bool) ($response['dispatched'] ?? true),
            ],
            'status' => 'success',
            'execution_ms' => max(1, (int) round((microtime(true) - $startedAt) * 1000)),
            'created_at' => now(),
        ]);

        return [
            'dispatched' => (bool) ($response['dispatched'] ?? true),
            'ai_connected' => true,
            'message' => (string) ($response['message'] ?? "PO {$order->po_code} berhasil dikirim oleh Agentic AI ke mitra pemasok."),
            'response' => $response,
        ];
    }

    /**
     * Switch a SupplierOrder to a fallback supplier and dispatch immediately if requested.
     */
    public function switchSupplier(SupplierOrder $order, Supplier $fallbackSupplier, User $owner, bool $dispatchImmediately = true): array
    {
        $startedAt = microtime(true);

        DB::transaction(function () use ($order, $fallbackSupplier, $owner): void {
            $locked = SupplierOrder::query()->lockForUpdate()->findOrFail($order->id);

            $locked->update([
                'supplier_id' => $fallbackSupplier->id,
                'status' => SupplierOrder::STATUS_DRAFT,
                'expected_delivery_date' => now()->addDays(max(1, (int) $fallbackSupplier->lead_time_days))->toDateString(),
                'approved_by_owner' => $owner->id,
                'approved_at' => now(),
                'supplier_response_note' => null,
                'supplier_responded_at' => null,
                'notes' => trim(($locked->notes ? $locked->notes.' | ' : '')."Dialihkan ke mitra cadangan {$fallbackSupplier->name} oleh {$owner->name}."),
            ]);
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
                'action_url' => route('owner.stock-alerts.index'),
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
     * Process 1-click confirmation from a supplier using their signed token.
     */
    public function handleSupplierConfirmation(string $plainToken, string $decision, ?string $note = null): SupplierOrder
    {
        $tokenHash = hash('sha256', $plainToken);

        return DB::transaction(function () use ($tokenHash, $decision, $note): SupplierOrder {
            /** @var SupplierOrder|null $order */
            $order = SupplierOrder::query()
                ->with(['supplier', 'stockAlert'])
                ->where('confirmation_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                throw ValidationException::withMessages([
                    'token' => 'Tautan konfirmasi PO tidak ditemukan atau tidak valid.',
                ]);
            }

            if ($order->confirmation_expires_at && $order->confirmation_expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'token' => 'Tautan konfirmasi PO telah kedaluwarsa.',
                ]);
            }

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

            if ($order->stockAlert && $decision === 'confirm') {
                $order->stockAlert->update([
                    'status' => StockAlert::STATUS_CONFIRMED_BY_SUPPLIER,
                ]);
            }

            SupplierCommunication::create([
                'supplier_order_id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'channel' => 'webhook',
                'direction' => 'inbound_supplier',
                'recipient' => 'BRISE-Agent BI',
                'message_body' => strtoupper($decision).': '.$cleanNote,
                'delivery_status' => 'received',
                'idempotency_key' => 'sup-resp-'.$order->po_code.'-'.Str::random(8),
                'sent_at' => now(),
            ]);

            $notifTitle = $decision === 'confirm'
                ? "Mitra Mengonfirmasi PO {$order->po_code}"
                : "Mitra Menolak / Stok Kosong pada PO {$order->po_code}";

            $notifBody = "{$order->supplier?->name}: {$cleanNote}";

            foreach ([User::ROLE_OWNER, User::ROLE_MANAGER] as $roleTarget) {
                AppNotification::create([
                    'recipient_id' => null,
                    'role_target' => $roleTarget,
                    'type' => $decision === 'confirm' ? 'supplier_confirmed' : 'supplier_rejected',
                    'title' => $notifTitle,
                    'body' => $notifBody,
                    'action_url' => $roleTarget === User::ROLE_OWNER
                        ? route('owner.stock-alerts.index', ['selected' => $order->stock_alert_id])
                        : route('manager.suppliers.index'),
                    'payload' => ['po_code' => $order->po_code, 'decision' => $decision],
                ]);
            }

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

            return $order->fresh(['supplier', 'stockAlert']);
        });
    }
}
