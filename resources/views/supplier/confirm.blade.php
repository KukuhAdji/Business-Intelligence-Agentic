@extends('layouts.portal')

@section('title', 'Konfirmasi PO Mitra Pemasok')

@section('content')
<section class="max-w-3xl mx-auto px-5 sm:px-8 py-12 space-y-6">
    <div class="space-y-2">
        <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Portal Konfirmasi Mitra Stok</p>
        <h1 class="font-serif text-3xl sm:text-4xl font-semibold text-ink">
            Konfirmasi Purchase Order <span class="font-mono text-2xl sm:text-3xl text-burgundy">{{ $order->po_code }}</span>
        </h1>
        <p class="text-sm text-muted-mono">
            Ditujukan kepada <strong class="text-ink">{{ $order->supplier?->name }}</strong> ({{ $order->supplier?->contact_name }}).
        </p>
    </div>

    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-6 sm:p-7 space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs bg-[#FAF7F1] rounded-xl p-4 border border-[#241A15]/10">
            <div>
                <p class="font-mono uppercase text-[10px] text-muted-mono">Status PO Saat Ini</p>
                <p class="font-semibold text-ink mt-1">{{ str_replace('_', ' ', strtoupper($order->status)) }}</p>
            </div>
            <div>
                <p class="font-mono uppercase text-[10px] text-muted-mono">Target Pengiriman</p>
                <p class="font-mono font-semibold text-ink mt-1">{{ $order->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}</p>
            </div>
            <div>
                <p class="font-mono uppercase text-[10px] text-muted-mono">Total Nilai PO</p>
                <p class="font-mono font-bold text-burgundy mt-1">Rp {{ number_format($order->total_idr, 0, ',', '.') }}</p>
            </div>
        </div>

        <div class="overflow-x-auto border border-[#241A15]/10 rounded-xl">
            <table class="min-w-full text-xs sm:text-sm">
                <thead class="bg-[#FAF7F1] font-mono text-[10px] uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-4 py-3 text-left">SKU</th>
                        <th class="px-4 py-3 text-left">Bahan Baku</th>
                        <th class="px-4 py-3 text-right">Kuantitas</th>
                        <th class="px-4 py-3 text-right">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8">
                    @foreach (($order->items ?? []) as $item)
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-muted-mono">{{ $item['ingredient_sku'] ?? '-' }}</td>
                            <td class="px-4 py-3 font-semibold text-ink">{{ $item['ingredient_name'] ?? '-' }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format((float) ($item['quantity'] ?? 0), 0, ',', '.') }} {{ $item['unit'] ?? '' }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold tabular-nums">Rp {{ number_format((int) ($item['subtotal_idr'] ?? 0), 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($order->pdf_storage_path)
            <div>
                <a href="{{ asset('storage/'.$order->pdf_storage_path) }}" target="_blank" rel="noopener"
                   class="inline-flex items-center min-h-11 px-4 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink transition-colors">
                    Unduh Dokumen PDF PO Resmi
                </a>
            </div>
        @endif

        @if ($isExpired)
            <div class="rounded-xl bg-[#FFFBEB] border border-[#FDE68A] p-4 text-sm text-[#92400E]">
                Tautan konfirmasi ini sudah kedaluwarsa. Hubungi tim operasional BRISE Coffee &amp; Eatery Jember untuk tautan baru.
            </div>
        @elseif (in_array($order->status, ['confirmed_by_supplier', 'rejected_by_supplier', 'delivered'], true))
            <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] p-4 text-sm text-[#065F46] space-y-1">
                <p class="font-semibold">Respons Anda sudah tercatat pada sistem BRISE.</p>
                @if ($order->supplier_response_note)
                    <p class="text-xs">Catatan: {{ $order->supplier_response_note }}</p>
                @endif
            </div>
        @else
            <form method="POST" action="{{ route('supplier.confirm.respond', ['token' => $token]) }}" class="space-y-4 pt-2 border-t border-[#241A15]/10">
                @csrf
                <div>
                    <label for="note" class="block text-xs font-semibold text-ink mb-1.5">Catatan Pengiriman atau Revisi Kuantitas (Opsional)</label>
                    <textarea id="note" name="note" rows="3"
                              placeholder="Contoh: Siap kirim besok pagi pukul 06.30 WIB sesuai jadwal."
                              class="w-full rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy"></textarea>
                </div>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" name="decision" value="confirm"
                            class="min-h-11 px-6 rounded-xl bg-[#065F46] hover:bg-emerald-900 text-white text-sm font-semibold transition-colors">
                        Sanggup Kirim Sesuai Jadwal
                    </button>
                    <button type="submit" name="decision" value="reject"
                            class="min-h-11 px-5 rounded-xl border border-[#FECDD3] bg-[#FFF1F2] hover:bg-rose-100 text-[#9F1239] text-sm font-semibold transition-colors">
                        Stok Kosong / Tidak Dapat Memenuhi
                    </button>
                </div>
            </form>
        @endif
    </div>
</section>
@endsection
