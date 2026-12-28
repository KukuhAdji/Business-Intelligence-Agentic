@extends('layouts.portal')

@section('title', 'Konfirmasi Permintaan Stok Mitra')

@section('content')
@php
    $ownerPhone = $ownerContact['phone'] ?? '087855473436';
    $ownerWaDigits = $ownerContact['whatsapp_digits'] ?? '6287855473436';
    $waText = rawurlencode(
        $order
            ? "Halo Pemilik BRISE Jember, saya dari {$order->supplier?->name} terkait permintaan stok {$order->po_code} yang sudah saya ACC."
            : 'Halo Pemilik BRISE Jember, saya ingin berkoordinasi terkait permintaan stok.'
    );
@endphp

<section class="max-w-3xl mx-auto px-5 sm:px-8 py-10 sm:py-14 space-y-6">
    @if (in_array($state, ['confirmed', 'already_confirmed'], true) && $order)
        <div class="bg-ivory rounded-2xl border border-[#A7F3D0] shadow-xs overflow-hidden">
            <div class="bg-[#065F46] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#D1FAE5]">
                    Konfirmasi Permintaan Stok (1x24 Jam) Berhasil
                </p>
                <h1 class="font-serif text-3xl sm:text-4xl font-semibold leading-tight text-[#FAF7F1]">
                    Permintaan stock sudah kamu acc
                </h1>
            </div>

            <div class="p-6 sm:p-8 space-y-6">
                <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] p-5 space-y-2">
                    <p class="text-base sm:text-lg font-semibold text-[#065F46] leading-relaxed">
                        Permintaan stock sudah kamu acc, silahkan hubungi owner pada nomer berikut apabila ada yang ingin disampaikan untuk koordinasi lanjut
                    </p>
                    <p class="text-xs text-[#065F46]/90">
                        Agentic AI BRISE juga telah mengirimkan laporan otomatis ke halaman Pemilik bahwa Anda telah menyetujui permintaan stok ini untuk diproses, dan akan menghubungi Anda kembali melalui email apabila dibutuhkan.
                    </p>
                </div>

                {{-- Owner Contact Card --}}
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/14 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">
                            Nomor WhatsApp / Telepon Owner BRISE
                        </p>
                        <p class="font-mono text-2xl sm:text-3xl font-bold text-burgundy tracking-wide tabular-nums">
                            {{ $ownerPhone }}
                        </p>
                        <p class="text-xs text-muted-mono">
                            {{ $ownerContact['name'] ?? 'Pemilik BRISE Coffee & Eatery Jember' }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2.5 shrink-0">
                        <a href="https://wa.me/{{ $ownerWaDigits }}?text={{ $waText }}"
                           target="_blank"
                           rel="noopener"
                           class="min-h-11 inline-flex items-center justify-center px-5 rounded-xl bg-[#065F46] hover:bg-emerald-900 text-[#FAF7F1] text-sm font-semibold transition-colors">
                            Hubungi Owner via WhatsApp
                        </a>
                        <a href="tel:{{ $ownerPhone }}"
                           class="min-h-11 inline-flex items-center justify-center px-4 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand text-ink text-sm font-semibold transition-colors">
                            Telepon Owner
                        </a>
                    </div>
                </div>

                {{-- PO Summary --}}
                <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs bg-[#FAF7F1] rounded-xl p-4 border border-[#241A15]/10">
                        <div>
                            <p class="font-mono uppercase text-[10px] text-muted-mono">Nomor PO</p>
                            <p class="font-mono font-bold text-burgundy mt-1">{{ $order->po_code }}</p>
                        </div>
                        <div>
                            <p class="font-mono uppercase text-[10px] text-muted-mono">Mitra Pemasok</p>
                            <p class="font-semibold text-ink mt-1">{{ $order->supplier?->name }}</p>
                        </div>
                        <div>
                            <p class="font-mono uppercase text-[10px] text-muted-mono">Target Pengiriman</p>
                            <p class="font-mono font-semibold text-ink mt-1">{{ $order->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}</p>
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
                                <tr class="bg-[#FAF7F1]">
                                    <td colspan="3" class="px-4 py-3 font-semibold text-ink">Total Nilai PO</td>
                                    <td class="px-4 py-3 text-right font-mono font-bold text-burgundy tabular-nums">Rp {{ number_format($order->total_idr, 0, ',', '.') }}</td>
                                </tr>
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
                </div>

                {{-- Optional Delivery Note or Stock Issue Report --}}
                @if ($order->status !== 'delivered')
                    <details class="rounded-xl border border-[#241A15]/12 bg-[#FAF7F1] p-4">
                        <summary class="cursor-pointer text-xs font-semibold text-ink select-none py-1">
                            Tambahkan catatan jadwal pengiriman atau laporkan kendala stok (opsional)
                        </summary>
                        <form method="POST" action="{{ route('supplier.confirm.respond', ['token' => $token]) }}" class="space-y-4 pt-4 mt-3 border-t border-[#241A15]/10">
                            @csrf
                            <div>
                                <label for="note" class="block text-xs font-semibold text-ink mb-1.5">Catatan Pengiriman untuk Pemilik</label>
                                <textarea id="note" name="note" rows="3"
                                          placeholder="Contoh: Pesanan siap kami kirim besok pagi pukul 06.30 WIB."
                                          class="w-full rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy"></textarea>
                            </div>
                            <div class="flex flex-wrap gap-3">
                                <button type="submit" name="decision" value="confirm"
                                        class="min-h-11 px-5 rounded-xl bg-[#065F46] hover:bg-emerald-900 text-[#FAF7F1] text-xs font-semibold transition-colors">
                                    Kirim Catatan Pengiriman
                                </button>
                                <button type="submit" name="decision" value="reject"
                                        class="min-h-11 px-5 rounded-xl border border-[#FECDD3] bg-[#FFF1F2] hover:bg-rose-100 text-[#9F1239] text-xs font-semibold transition-colors">
                                    Laporkan Stok Kosong / Kendala
                                </button>
                            </div>
                        </form>
                    </details>
                @endif
            </div>
        </div>
    @elseif ($state === 'expired')
        <div class="bg-ivory rounded-2xl border border-[#FDE68A] shadow-xs overflow-hidden">
            <div class="bg-[#92400E] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#FEF3C7]">Batas Waktu 1x24 Jam Berakhir</p>
                <h1 class="font-serif text-3xl font-semibold leading-tight text-[#FAF7F1]">
                    Tautan konfirmasi permintaan stok sudah kedaluwarsa
                </h1>
            </div>
            <div class="p-6 sm:p-8 space-y-5">
                <p class="text-sm text-ink leading-relaxed">
                    Batas waktu konfirmasi 1x24 jam untuk {{ $order?->po_code ?? 'PO ini' }} telah berakhir sehingga sistem mengembalikan peringatan stok ke Pemilik BRISE. Jika pasokan masih tersedia, hubungi Pemilik secara langsung pada nomor berikut.
                </p>
                <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/14 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">Nomor WhatsApp Owner</p>
                        <p class="font-mono text-2xl font-bold text-burgundy mt-1 tabular-nums">{{ $ownerPhone }}</p>
                    </div>
                    <a href="https://wa.me/{{ $ownerWaDigits }}?text={{ $waText }}" target="_blank" rel="noopener"
                       class="min-h-11 inline-flex items-center justify-center px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                        Hubungi Owner via WhatsApp
                    </a>
                </div>
            </div>
        </div>
    @elseif ($state === 'rejected' && $order)
        <div class="bg-ivory rounded-2xl border border-[#FECDD3] shadow-xs overflow-hidden">
            <div class="bg-[#9F1239] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#FFE4E6]">Laporan Kendala Tercatat</p>
                <h1 class="font-serif text-3xl font-semibold leading-tight text-[#FAF7F1]">
                    Kendala stok pada {{ $order->po_code }} sudah diteruskan ke Owner
                </h1>
            </div>
            <div class="p-6 sm:p-8 space-y-5">
                @if ($order->supplier_response_note)
                    <div class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] p-4 text-sm text-[#9F1239]">
                        Catatan Anda: {{ $order->supplier_response_note }}
                    </div>
                @endif
                <p class="text-sm text-ink">
                    Apabila stok sudah kembali tersedia atau perlu koordinasi lanjutan, hubungi Owner BRISE di nomor <strong class="font-mono text-burgundy">{{ $ownerPhone }}</strong>.
                </p>
                <a href="https://wa.me/{{ $ownerWaDigits }}?text={{ $waText }}" target="_blank" rel="noopener"
                   class="min-h-11 inline-flex items-center justify-center px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                    Hubungi Owner via WhatsApp
                </a>
            </div>
        </div>
    @else
        <div class="bg-ivory rounded-2xl border border-[#FDE68A] shadow-xs overflow-hidden">
            <div class="bg-[#92400E] text-[#FAF7F1] px-6 sm:px-8 py-6 space-y-2">
                <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-[#FEF3C7]">Tautan Tidak Ditemukan</p>
                <h1 class="font-serif text-3xl font-semibold leading-tight text-[#FAF7F1]">
                    Tautan konfirmasi permintaan stok tidak valid
                </h1>
            </div>
            <div class="p-6 sm:p-8 space-y-5">
                <p class="text-sm text-ink leading-relaxed">
                    Tautan konfirmasi tidak ditemukan atau sudah digantikan dengan pengiriman ulang terbaru. Silakan periksa email terbaru dari BRISE Agentic AI atau hubungi Owner di nomor <strong class="font-mono text-burgundy">{{ $ownerPhone }}</strong>.
                </p>
                <a href="https://wa.me/{{ $ownerWaDigits }}?text={{ $waText }}" target="_blank" rel="noopener"
                   class="min-h-11 inline-flex items-center justify-center px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-sm font-semibold transition-colors">
                    Hubungi Owner via WhatsApp
                </a>
            </div>
        </div>
    @endif
</section>
@endsection
