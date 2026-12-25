@extends('layouts.app')

@section('title', 'Peringatan Stok & Status Mitra')
@section('header', 'Pusat Peringatan Stok Bulan Depan & Status Mitra')

@section('content')
<div class="space-y-6">
    {{-- Status Tabs --}}
    <div class="flex flex-wrap gap-2">
        @php
            $tabs = [
                'all' => ['Semua', $counts['all']],
                'notified_owner' => ['Menunggu Arahan', $counts['notified_owner']],
                'po_dispatched' => ['AI Hubungi Mitra', $counts['po_dispatched']],
                'confirmed_by_supplier' => ['Dikonfirmasi Mitra', $counts['confirmed_by_supplier']],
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
            <p class="text-xs text-muted-mono">Peringatan stok bulan depan diterbitkan otomatis segera setelah Manager menjalankan analisa N-HiTS 30 hari.</p>
        </div>
    @else
        {{-- 7:5 Master-Detail Layout --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Left (5/12): Stock Alerts List --}}
            <div class="lg:col-span-5 space-y-3">
                @foreach ($alerts as $alert)
                    @php
                        $isActive = $selectedAlert?->id === $alert->id;
                        $po = $alert->supplierOrders->sortByDesc('id')->first();
                    @endphp
                    <a href="{{ route('owner.stock-alerts.index', ['status' => $statusFilter, 'selected' => $alert->id]) }}"
                       class="block rounded-2xl border p-4 transition-colors {{ $isActive ? 'bg-[#EFE7D8] border-burgundy' : 'bg-ivory border-[#241A15]/12 hover:bg-[#FAF7F1]' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div>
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
                        <div class="flex items-center justify-between gap-2 mt-2 pt-2 border-t border-[#241A15]/10 text-[11px]">
                            <span class="text-ink font-medium">{{ $po?->supplier?->name ?? $alert->ingredient?->preferredSupplier?->name ?? '-' }}</span>
                            <span class="font-mono text-muted-mono">{{ $po ? $po->po_code.' · '.$po->status : $alert->status }}</span>
                        </div>
                    </a>
                @endforeach
            </div>

            {{-- Right (7/12): Detail Evidence, PO, Communications & Direct Owner Commands --}}
            @if ($selectedAlert)
                @php
                    $activeOrder = $selectedAlert->supplierOrders->sortByDesc('id')->first();
                @endphp
                <div class="lg:col-span-7 bg-ivory rounded-2xl border border-[#241A15]/10 p-6 shadow-xs space-y-5">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#241A15]/10 pb-4">
                        <div>
                            <p class="font-mono text-[11px] text-burgundy font-semibold">{{ $selectedAlert->alert_code }} &middot; Run {{ $selectedAlert->forecastRun?->run_code }}</p>
                            <h2 class="font-serif text-2xl font-semibold text-ink">{{ $selectedAlert->ingredient?->name }}</h2>
                            <p class="text-xs text-muted-mono">
                                Estimasi stok habis: <strong class="font-mono text-[#9F1239]">{{ $selectedAlert->projected_stockout_date?->translatedFormat('d M Y') ?? '-' }}</strong>
                            </p>
                        </div>
                        @if ($activeOrder)
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('owner.po.print', $activeOrder) }}" target="_blank"
                                   class="min-h-10 inline-flex items-center px-3.5 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink">
                                    Pratinjau Cetak PO
                                </a>
                                @if ($activeOrder->pdf_storage_path)
                                    <a href="{{ asset('storage/'.$activeOrder->pdf_storage_path) }}" target="_blank" rel="noopener"
                                       class="min-h-10 inline-flex items-center px-3.5 rounded-xl bg-[#241A15] text-[#F6F1E7] text-xs font-semibold">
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

                    {{-- PO Details & Owner Actions --}}
                    @if ($activeOrder)
                        <div class="rounded-xl border border-[#241A15]/12 p-4 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="font-mono text-xs font-bold text-ink">{{ $activeOrder->po_code }} &middot; {{ $activeOrder->supplier?->name }}</p>
                                    <p class="text-xs text-muted-mono">
                                        Target Kirim: {{ $activeOrder->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}
                                        &middot; Total: <strong class="font-mono text-ink">Rp {{ number_format($activeOrder->total_idr, 0, ',', '.') }}</strong>
                                    </p>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-sand text-ink">
                                    {{ str_replace('_', ' ', strtoupper($activeOrder->status)) }}
                                </span>
                            </div>

                            @if ($activeOrder->supplier_response_note)
                                <div class="rounded-lg bg-[#FAF7F1] border border-[#241A15]/12 p-3 text-xs">
                                    <p class="font-semibold text-ink">Respons Mitra Pemasok:</p>
                                    <p class="text-muted-mono mt-0.5">{{ $activeOrder->supplier_response_note }}</p>
                                </div>
                            @endif

                            {{-- Direct Owner Command Buttons --}}
                            @if ($activeOrder->status !== 'delivered')
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2 border-t border-[#241A15]/10">
                                    <form method="POST" action="{{ route('owner.stock-alerts.dispatch', $activeOrder) }}" class="space-y-2">
                                        @csrf
                                        <label for="dispatch_note" class="block text-xs font-semibold text-ink">Instruksi Pengiriman PO ke Mitra</label>
                                        <input id="dispatch_note" type="text" name="note" placeholder="Catatan opsional ke pemasok"
                                               class="w-full min-h-10 rounded-xl border border-[#241A15]/18 bg-white px-3 text-xs">
                                        <button type="submit"
                                                class="w-full min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                                            Perintahkan AI Kirim PO Sekarang
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('owner.stock-alerts.switch-supplier', $activeOrder) }}" class="space-y-2">
                                        @csrf
                                        <label for="fallback_sup" class="block text-xs font-semibold text-ink">Alihkan ke Mitra Pemasok Cadangan</label>
                                        <select id="fallback_sup" name="supplier_id" class="w-full min-h-10 rounded-xl border border-[#241A15]/18 bg-white px-3 text-xs">
                                            @foreach ($allSuppliers as $sup)
                                                <option value="{{ $sup->id }}" @selected($sup->id === $selectedAlert->ingredient?->fallback_supplier_id)>
                                                    {{ $sup->code }} : {{ $sup->name }} (Lead {{ $sup->lead_time_days }} hr)
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="submit"
                                                class="w-full min-h-11 px-4 rounded-xl border border-[#241A15]/25 bg-[#FAF7F1] hover:bg-sand text-ink text-xs font-semibold">
                                            Alihkan &amp; Kirim ke Mitra Cadangan
                                        </button>
                                    </form>
                                </div>
                            @endif

                            {{-- Supplier Communications Log --}}
                            <div class="pt-3 border-t border-[#241A15]/10 space-y-2">
                                <p class="font-mono text-[10px] uppercase tracking-wider font-semibold text-muted-mono">Log Korespondensi Agentic AI &amp; Mitra</p>
                                @forelse ($activeOrder->communications->sortByDesc('sent_at') as $comm)
                                    <div class="rounded-lg bg-[#FAF7F1] border border-[#241A15]/10 p-3 text-xs space-y-1">
                                        <div class="flex items-center justify-between gap-2 font-mono text-[10px] text-muted-mono">
                                            <span>{{ strtoupper($comm->channel) }} &middot; {{ $comm->direction === 'inbound_supplier' ? 'BALASAN MITRA' : 'KIRIM AI' }} &middot; {{ $comm->recipient }}</span>
                                            <span>{{ $comm->sent_at?->translatedFormat('d M H:i') }}</span>
                                        </div>
                                        <p class="text-ink whitespace-pre-line">{{ $comm->message_body }}</p>
                                    </div>
                                @empty
                                    <p class="text-xs text-muted-mono">Belum ada pesan keluar untuk PO ini. Klik Perintahkan AI Kirim PO Sekarang di atas.</p>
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
