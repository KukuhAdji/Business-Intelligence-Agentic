@extends('layouts.app')

@section('title', 'Peringatan Stok & Status Mitra')
@section('header', 'Pusat Peringatan Stok Bulan Depan & Status Mitra')

@section('content')
@php
    $poStatusLabels = [
        'draft' => ['Menunggu ACC Owner', 'bg-[#FFFBEB] text-[#92400E] border border-[#FDE68A]'],
        'sent_by_ai' => ['Email AI Terkirim (1x24 Jam)', 'bg-sand text-ink border border-[#241A15]/15'],
        'confirmed_by_supplier' => ['ACC Supplier (Sedang Diproses)', 'bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]'],
        'rejected_by_supplier' => ['Ditolak / Kendala Stok', 'bg-[#FFF1F2] text-[#9F1239] border border-[#FECDD3]'],
        'expired_unconfirmed' => ['Kedaluwarsa (>1x24 Jam)', 'bg-[#FFF1F2] text-[#9F1239] border border-[#FECDD3]'],
        'delivered' => ['Barang Diterima', 'bg-[#ECFDF5] text-[#065F46] border border-[#A7F3D0]'],
    ];
    $unreadAccMessages = ($supplierAccMessages ?? collect())->whereNull('read_at');
@endphp

<div class="space-y-6">
    {{-- Unread AI Agentic Supplier Confirmation Updates Banner --}}
    @if ($unreadAccMessages->isNotEmpty())
        <section class="bg-[#ECFDF5] rounded-2xl border border-[#A7F3D0] p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-mono text-[11px] uppercase tracking-[0.14em] font-bold text-[#065F46]">
                    Pesan Agentic AI: Supplier Sudah ACC ({{ $unreadAccMessages->count() }} Baru)
                </p>
            </div>
            <div class="space-y-2.5">
                @foreach ($unreadAccMessages->take(3) as $accMsg)
                    @php
                        $p = is_array($accMsg->payload) ? $accMsg->payload : [];
                    @endphp
                    <div class="rounded-xl bg-ivory border border-[#A7F3D0] p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-1 min-w-0">
                            <p class="text-sm font-semibold text-ink">{{ $accMsg->title }}</p>
                            <p class="text-xs sm:text-sm text-ink/90 leading-relaxed">{{ $accMsg->body }}</p>
                            <p class="font-mono text-[11px] text-muted-mono">
                                {{ $accMsg->created_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB
                                @if (! empty($p['supplier_email']))
                                    &middot; Email supplier: {{ $p['supplier_email'] }}
                                @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            @if (! empty($p['stock_alert_id']))
                                <a href="{{ route('owner.stock-alerts.index', ['selected' => $p['stock_alert_id']]) }}"
                                   class="min-h-11 inline-flex items-center px-3.5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold transition-colors">
                                    Buka Alert
                                </a>
                            @endif
                            <form method="POST" action="{{ route('notifications.read', $accMsg) }}">
                                @csrf
                                <button type="submit"
                                        class="min-h-11 inline-flex items-center px-3.5 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink transition-colors">
                                    Tandai Dibaca
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Status Tabs --}}
    <div class="flex flex-wrap gap-2">
        @php
            $tabs = [
                'all' => ['Semua', $counts['all']],
                'notified_owner' => ['Menunggu ACC Owner', $counts['notified_owner']],
                'po_dispatched' => ['Email AI Terkirim (1x24j)', $counts['po_dispatched']],
                'confirmed_by_supplier' => ['ACC Supplier', $counts['confirmed_by_supplier']],
                'resolved' => ['Selesai Diterima', $counts['resolved']],
            ];
        @endphp
        @foreach ($tabs as $key => [$label, $cnt])
            <a href="{{ route('owner.stock-alerts.index', ['status' => $key]) }}"
               class="min-h-11 inline-flex items-center gap-2 px-4 rounded-xl text-xs font-semibold border transition-colors {{ $statusFilter === $key ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/14 hover:bg-sand/60' }}">
                <span>{{ $label }}</span>
                <span class="font-mono px-2 py-0.5 rounded-full text-[11px] tabular-nums {{ $statusFilter === $key ? 'bg-[#FAF7F1]/20 text-[#FAF7F1]' : 'bg-sand text-ink' }}">{{ $cnt }}</span>
            </a>
        @endforeach
    </div>

    @if ($alerts->isEmpty())
        <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-10 text-center space-y-2">
            <p class="text-sm font-semibold text-ink">Belum ada peringatan stok pada filter status ini.</p>
            <p class="text-xs text-muted-mono">Peringatan stok bulan depan diterbitkan otomatis oleh Agentic AI setelah Manager menjalankan analisa N-HiTS 30 hari, lalu seluruh draf PO menunggu ACC Anda.</p>
        </div>
    @else
        {{-- 5:7 Master-Detail Layout --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Left (5/12): Stock Alerts List --}}
            <div class="lg:col-span-5 space-y-3">
                @foreach ($alerts as $alert)
                    @php
                        $isActive = $selectedAlert?->id === $alert->id;
                        $po = $alert->supplierOrders->sortByDesc('id')->first();
                        $poMeta = $po ? ($poStatusLabels[$po->status] ?? [$po->status, 'bg-sand text-ink']) : null;
                    @endphp
                    <a href="{{ route('owner.stock-alerts.index', ['status' => $statusFilter, 'selected' => $alert->id]) }}"
                       class="block rounded-2xl border p-4 transition-colors {{ $isActive ? 'bg-[#EFE7D8] border-burgundy' : 'bg-ivory border-[#241A15]/12 hover:bg-[#FAF7F1]' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-mono text-[10px] font-bold text-burgundy">{{ $alert->alert_code }}</p>
                                <h2 class="font-serif text-lg font-semibold text-ink leading-snug">{{ $alert->ingredient?->name }}</h2>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold shrink-0 {{ $alert->severity === 'critical' ? 'bg-[#FFF1F2] text-[#9F1239] border border-[#FECDD3]' : 'bg-[#FFFBEB] text-[#92400E] border border-[#FDE68A]' }}">
                                {{ $alert->severity === 'critical' ? 'Kritis' : 'Waspada' }}
                            </span>
                        </div>
                        <p class="font-mono text-xs text-muted-mono mt-1.5 tabular-nums">
                            Stok {{ number_format((float) $alert->current_stock_snapshot, 0, ',', '.') }} vs 30hr {{ number_format((float) $alert->projected_demand_30d, 0, ',', '.') }} {{ $alert->ingredient?->unit }}
                        </p>
                        <div class="flex flex-wrap items-center justify-between gap-2 mt-2 pt-2 border-t border-[#241A15]/10 text-[11px]">
                            <span class="text-ink font-medium">{{ $po?->supplier?->name ?? $alert->ingredient?->preferredSupplier?->name ?? '-' }}</span>
                            <span class="font-mono text-muted-mono">{{ $po ? $po->po_code.' · '.($poMeta[0] ?? $po->status) : $alert->status }}</span>
                        </div>
                    </a>
                @endforeach
            </div>

            {{-- Right (7/12): Detail Evidence, PO, AI Email Dispatch & Communications --}}
            @if ($selectedAlert)
                @php
                    $activeOrder = $selectedAlert->supplierOrders->sortByDesc('id')->first();
                    $activeBadge = $activeOrder
                        ? ($poStatusLabels[$activeOrder->status] ?? [strtoupper($activeOrder->status), 'bg-sand text-ink'])
                        : null;
                    $matchingAiAccMsg = $activeOrder
                        ? ($supplierAccMessages ?? collect())->first(fn ($m): bool => (($m->payload['po_code'] ?? null) === $activeOrder->po_code))
                        : null;
                @endphp
                <div class="lg:col-span-7 bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-5">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#241A15]/10 pb-4">
                        <div class="min-w-0">
                            <p class="font-mono text-[11px] text-burgundy font-semibold">{{ $selectedAlert->alert_code }} &middot; Run {{ $selectedAlert->forecastRun?->run_code }}</p>
                            <h2 class="font-serif text-2xl font-semibold text-ink">{{ $selectedAlert->ingredient?->name }}</h2>
                            <p class="text-xs text-muted-mono">
                                Estimasi stok habis: <strong class="font-mono text-[#9F1239]">{{ $selectedAlert->projected_stockout_date?->translatedFormat('d M Y') ?? '-' }}</strong>
                            </p>
                        </div>
                        @if ($activeOrder)
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('owner.po.print', $activeOrder) }}" target="_blank"
                                   class="min-h-11 inline-flex items-center px-4 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink transition-colors">
                                    Pratinjau Cetak PO
                                </a>
                                @if ($activeOrder->pdf_storage_path)
                                    <a href="{{ asset('storage/'.$activeOrder->pdf_storage_path) }}" target="_blank" rel="noopener"
                                       class="min-h-11 inline-flex items-center px-4 rounded-xl bg-[#241A15] hover:bg-[#3a2c24] text-[#F6F1E7] text-xs font-semibold transition-colors">
                                        Unduh PDF PO
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- 30-Day N-HiTS Evidence Grid --}}
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                        <div class="bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                            <p class="text-muted-mono">Stok Snapshot</p>
                            <p class="font-mono font-bold text-ink mt-1 tabular-nums">{{ number_format((float) $selectedAlert->current_stock_snapshot, 0, ',', '.') }} {{ $selectedAlert->ingredient?->unit }}</p>
                        </div>
                        <div class="bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                            <p class="text-muted-mono">Kebutuhan 30 Hr (q50)</p>
                            <p class="font-mono font-bold text-burgundy mt-1 tabular-nums">{{ number_format((float) $selectedAlert->projected_demand_30d, 0, ',', '.') }} {{ $selectedAlert->ingredient?->unit }}</p>
                        </div>
                        <div class="bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                            <p class="text-muted-mono">Batas Lonjakan (q90)</p>
                            <p class="font-mono font-bold text-ink mt-1 tabular-nums">{{ number_format((float) $selectedAlert->projected_demand_q90, 0, ',', '.') }} {{ $selectedAlert->ingredient?->unit }}</p>
                        </div>
                        <div class="bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                            <p class="text-muted-mono">ROP Dinamis</p>
                            <p class="font-mono font-bold text-ink mt-1 tabular-nums">{{ number_format((float) $selectedAlert->rop_suggested, 0, ',', '.') }} {{ $selectedAlert->ingredient?->unit }}</p>
                        </div>
                    </div>

                    {{-- Split Delivery Plan for Perishable Ingredients --}}
                    @if (! empty($selectedAlert->split_delivery_plan))
                        <div class="rounded-xl bg-[#FFFBEB] border border-[#FDE68A] p-4 space-y-2 text-xs">
                            <p class="font-mono text-[10px] uppercase tracking-wider font-bold text-[#92400E]">
                                Jadwal Split Delivery Bahan Perishable (Umur Simpan {{ $selectedAlert->ingredient?->shelf_life_days }} Hari)
                            </p>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                @foreach ($selectedAlert->split_delivery_plan as $batch)
                                    <div class="bg-ivory rounded-lg p-2 border border-[#FDE68A]">
                                        <p class="font-mono font-semibold text-ink">Batch {{ $batch['batch'] }}</p>
                                        <p class="font-mono text-burgundy">{{ number_format((float) $batch['qty'], 0, ',', '.') }} {{ $batch['unit'] }}</p>
                                        <p class="font-mono text-[10px] text-muted-mono">{{ $batch['target_date'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- PO Details & Owner ACC Actions --}}
                    @if ($activeOrder)
                        <div class="rounded-xl border border-[#241A15]/12 p-4 sm:p-5 space-y-4">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="font-mono text-xs font-bold text-ink">{{ $activeOrder->po_code }} &middot; {{ $activeOrder->supplier?->name }}</p>
                                    <p class="text-xs text-muted-mono mt-0.5">
                                        Email Supplier: <span class="font-mono text-ink">{{ $activeOrder->supplier?->email ?? '-' }}</span>
                                        &middot; Target Kirim: {{ $activeOrder->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}
                                        &middot; Total: <strong class="font-mono text-ink">Rp {{ number_format($activeOrder->total_idr, 0, ',', '.') }}</strong>
                                    </p>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $activeBadge[1] ?? 'bg-sand text-ink' }}">
                                    {{ $activeBadge[0] ?? strtoupper($activeOrder->status) }}
                                </span>
                            </div>

                            {{-- Active 1x24h Waiting Deadline --}}
                            @if ($activeOrder->status === 'sent_by_ai' && $activeOrder->confirmation_expires_at)
                                <div class="rounded-xl bg-[#FFFBEB] border border-[#FDE68A] p-3.5 text-xs text-[#92400E] space-y-1">
                                    <p class="font-semibold">Menunggu konfirmasi supplier (batas 1x24 jam)</p>
                                    <p>
                                        Agentic AI sudah mengirim email ke <strong class="font-mono">{{ $activeOrder->supplier?->email ?? '-' }}</strong>.
                                        Batas tombol konfirmasi: <strong class="font-mono">{{ $activeOrder->confirmation_expires_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB</strong>.
                                    </p>
                                </div>
                            @endif

                            {{-- Supplier Confirmed AI Agentic Message Box --}}
                            @if ($activeOrder->status === 'confirmed_by_supplier')
                                <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] p-4 space-y-1.5">
                                    <p class="font-mono text-[10px] uppercase tracking-[0.12em] font-bold text-[#065F46]">
                                        Pesan Agentic AI untuk Pemilik
                                    </p>
                                    <p class="text-sm font-medium text-[#065F46] leading-relaxed">
                                        {{ $matchingAiAccMsg?->body ?? ($activeOrder->supplier?->name.' sudah ACC untuk memproses permintaan stok '.$activeOrder->po_code.', dan akan dihubungi kembali melalui email ('.($activeOrder->supplier?->email ?? '-').') apabila dibutuhkan.') }}
                                    </p>
                                    @if ($activeOrder->supplier_responded_at)
                                        <p class="font-mono text-[11px] text-[#065F46]/85">
                                            Dikonfirmasi pada {{ $activeOrder->supplier_responded_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB
                                        </p>
                                    @endif
                                </div>
                            @elseif ($activeOrder->supplier_response_note)
                                <div class="rounded-lg bg-[#FAF7F1] border border-[#241A15]/12 p-3 text-xs">
                                    <p class="font-semibold text-ink">Respons Mitra Pemasok:</p>
                                    <p class="text-muted-mono mt-0.5">{{ $activeOrder->supplier_response_note }}</p>
                                </div>
                            @endif

                            {{-- Direct Owner ACC & Fallback Supplier Commands --}}
                            @if ($activeOrder->status !== 'delivered')
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-3 border-t border-[#241A15]/10">
                                    @if ($activeOrder->status === 'confirmed_by_supplier')
                                        <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] p-4 text-xs text-[#065F46] space-y-1.5 flex flex-col justify-center">
                                            <p class="font-semibold">PO Sudah Dikonfirmasi Pemasok</p>
                                            <p class="leading-relaxed">
                                                Email permintaan pasokan telah di-ACC oleh {{ $activeOrder->supplier?->name }}. Tunggu penerimaan barang fisik dicatat oleh Manager, atau gunakan panel di samping jika perlu mengalihkan ke pemasok cadangan.
                                            </p>
                                        </div>
                                    @else
                                        <form method="POST"
                                              action="{{ route('owner.stock-alerts.dispatch', $activeOrder) }}"
                                              x-data="{ dispatching: false }"
                                              class="space-y-2.5">
                                            @csrf
                                            <label for="dispatch_note" class="block text-xs font-semibold text-ink">
                                                ACC Alert &amp; Catatan ke Pemasok (Opsional)
                                            </label>
                                            <input id="dispatch_note" type="text" name="note" placeholder="Catatan opsional untuk disisipkan di email"
                                                   class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 text-xs text-ink">
                                            <button type="button"
                                                    :disabled="dispatching"
                                                    @click="$dispatch('brise-confirm', {
                                                        title: 'ACC Alert & Kirim Email ke Pemasok?',
                                                        message: 'Email permintaan pasokan ' + @js($activeOrder->po_code) + ' akan dikirim ke ' + @js($activeOrder->supplier?->name ?? 'pemasok') + ' (' + @js($activeOrder->supplier?->email ?? '-') + ').',
                                                        confirmText: 'Ya, Kirim Email',
                                                        variant: 'brand',
                                                        onConfirm: () => { dispatching = true; $el.closest('form').submit(); }
                                                    })"
                                                    class="w-full min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark disabled:opacity-60 text-[#FAF7F1] text-xs font-semibold transition-colors">
                                                <span x-text="dispatching ? 'Menyusun & Mengirim Email...' : '{{ $activeOrder->status === 'sent_by_ai' ? 'Kirim Ulang Email AI (1x24 Jam)' : 'ACC Alert & Kirim Email AI ke Supplier' }}'"></span>
                                            </button>
                                            <p class="text-[11px] text-muted-mono">
                                                Agentic AI menyusun email dinamis (bukan template statis) dengan tombol konfirmasi 1x24 jam ke {{ $activeOrder->supplier?->email ?? '-' }}.
                                            </p>
                                        </form>
                                    @endif

                                    <form method="POST"
                                          action="{{ route('owner.stock-alerts.switch-supplier', $activeOrder) }}"
                                          x-data="{ switching: false }"
                                          class="space-y-2.5">
                                        @csrf
                                        <label for="fallback_sup" class="block text-xs font-semibold text-ink">Alihkan ke Pemasok Cadangan</label>
                                        <select id="fallback_sup" name="supplier_id" class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 text-xs text-ink">
                                            @foreach ($allSuppliers as $sup)
                                                <option value="{{ $sup->id }}" @selected($sup->id === $selectedAlert->ingredient?->fallback_supplier_id)>
                                                    {{ $sup->code }} : {{ $sup->name }} (Lead {{ $sup->lead_time_days }} hr)
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="button"
                                                :disabled="switching"
                                                @click="$dispatch('brise-confirm', {
                                                    title: 'Alihkan PO ke Pemasok Cadangan?',
                                                    message: 'Pesanan ' + @js($activeOrder->po_code) + ' akan dialihkan ke pemasok yang dipilih dan email permintaan pasokan baru akan langsung dikirim.',
                                                    confirmText: 'Ya, Alihkan & Kirim',
                                                    variant: 'brand',
                                                    onConfirm: () => { switching = true; $el.closest('form').submit(); }
                                                })"
                                                class="w-full min-h-11 px-4 rounded-xl border border-[#241A15]/25 bg-[#FAF7F1] hover:bg-sand disabled:opacity-60 text-ink text-xs font-semibold transition-colors">
                                            <span x-text="switching ? 'Mengalihkan & Mengirim Email...' : 'Alihkan & Kirim Email ke Pemasok Cadangan'"></span>
                                        </button>
                                    </form>
                                </div>
                            @endif

                            {{-- Supplier Communications Log --}}
                            <div class="pt-3 border-t border-[#241A15]/10 space-y-2.5">
                                <p class="font-mono text-[10px] uppercase tracking-wider font-semibold text-muted-mono">Log Email Hasil Generate Agentic AI &amp; Respons Mitra</p>
                                @forelse ($activeOrder->communications->sortByDesc('sent_at') as $comm)
                                    <div class="rounded-lg bg-[#FAF7F1] border border-[#241A15]/10 p-3.5 text-xs space-y-1.5">
                                        <div class="flex flex-wrap items-center justify-between gap-2 font-mono text-[10px] text-muted-mono">
                                            <span>
                                                {{ strtoupper($comm->channel) }} &middot;
                                                {{ $comm->direction === 'inbound_supplier' ? 'BALASAN MITRA' : 'EMAIL GENERATE AI' }} &middot;
                                                {{ $comm->recipient }} &middot;
                                                <strong class="{{ in_array($comm->delivery_status, ['sent', 'received'], true) ? 'text-[#065F46]' : 'text-[#92400E]' }}">
                                                    {{ strtoupper($comm->delivery_status) }}
                                                </strong>
                                            </span>
                                            <span>{{ $comm->sent_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M H:i') }} WIB</span>
                                        </div>
                                        <p class="text-ink whitespace-pre-line leading-relaxed">{{ $comm->message_body }}</p>
                                    </div>
                                @empty
                                    <p class="text-xs text-muted-mono">Belum ada email terkirim untuk PO ini. Klik ACC Alert &amp; Kirim Email AI ke Supplier di atas agar Agentic AI menyusun dan mengirim email.</p>
                                @endforelse
                            </div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
