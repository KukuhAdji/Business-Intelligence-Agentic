@extends('layouts.app')

@section('title', 'Mitra Stok & Log Kontak AI')
@section('header', 'Mitra Stok Barang & Riwayat Korespondensi AI')

@section('content')
<div class="space-y-6">
    {{-- Add Supplier Form --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
        <h2 class="font-serif text-xl font-semibold text-ink">Tambah Mitra Pemasok Baru</h2>
        <form method="POST" action="{{ route('manager.suppliers.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 items-end">
            @csrf
            <div>
                <label for="s_code" class="block text-xs font-semibold text-ink mb-1">Kode Mitra</label>
                <input id="s_code" type="text" name="code" required placeholder="SUP-05"
                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono">
            </div>
            <div>
                <label for="s_name" class="block text-xs font-semibold text-ink mb-1">Nama Mitra Pemasok</label>
                <input id="s_name" type="text" name="name" required placeholder="Nama CV / Koperasi"
                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
            </div>
            <div>
                <label for="s_contact" class="block text-xs font-semibold text-ink mb-1">Nama PIC</label>
                <input id="s_contact" type="text" name="contact_name" required placeholder="Nama kontak"
                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
            </div>
            <div>
                <label for="s_wa" class="block text-xs font-semibold text-ink mb-1">No. WhatsApp (628...)</label>
                <input id="s_wa" type="text" name="whatsapp_number" required placeholder="62812xxxxxxxx"
                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono">
            </div>
            <div>
                <label for="s_email" class="block text-xs font-semibold text-ink mb-1">Email Resmi</label>
                <input id="s_email" type="email" name="email" placeholder="order@mitra.id"
                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs">
            </div>
            <div>
                <label for="s_lead" class="block text-xs font-semibold text-ink mb-1">Lead Time (Hari)</label>
                <input id="s_lead" type="number" name="lead_time_days" required min="1" max="60" value="2"
                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono">
            </div>
            <div>
                <label for="s_rating" class="block text-xs font-semibold text-ink mb-1">Rating (1.0-5.0)</label>
                <input id="s_rating" type="number" name="rating" required step="0.05" min="1" max="5" value="4.5"
                       class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-xs font-mono">
            </div>
            <div>
                <button type="submit" class="w-full min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                    Tambah Mitra Stok
                </button>
            </div>
        </form>
    </section>

    {{-- Active Suppliers Directory --}}
    <section class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach ($suppliers as $sup)
            <article class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <span class="font-mono text-[11px] font-bold text-burgundy">{{ $sup->code }}</span>
                        <h3 class="font-serif text-xl font-semibold text-ink">{{ $sup->name }}</h3>
                        <p class="text-xs text-muted-mono">PIC: {{ $sup->contact_name }} &middot; Lead time <span class="font-mono font-semibold text-ink">{{ $sup->lead_time_days }} hari</span></p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $sup->is_active ? 'bg-[#ECFDF5] text-[#065F46]' : 'bg-sand text-muted-mono' }}">
                        {{ $sup->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                    <div>
                        <p class="text-muted-mono">WhatsApp Terverifikasi</p>
                        <p class="font-mono font-semibold text-ink">{{ $sup->whatsapp_number ?: $sup->phone }}</p>
                    </div>
                    <div>
                        <p class="text-muted-mono">Email PO</p>
                        <p class="font-mono text-ink truncate">{{ $sup->email ?: '-' }}</p>
                    </div>
                </div>

                @if ($sup->ingredients->isNotEmpty())
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($sup->ingredients as $ing)
                            <span class="px-2.5 py-0.5 rounded-full bg-sand text-ink font-mono text-[10px]">
                                {{ $ing->name }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </article>
        @endforeach
    </section>

    {{-- Supplier Orders & AI Communications History --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-[#241A15]/10">
            <h2 class="font-serif text-xl font-semibold text-ink">Riwayat PO &amp; Komunikasi Agentic AI ke Mitra Pemasok</h2>
            <p class="text-xs text-muted-mono">Seluruh pesan keluar otomatis WhatsApp/Email, dokumen PDF PO, dan respons konfirmasi dari mitra.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-xs sm:text-sm">
                <thead class="bg-[#FAF7F1] font-mono text-[10px] uppercase tracking-[0.14em] text-muted-mono">
                    <tr>
                        <th class="px-4 py-3 text-left">Waktu</th>
                        <th class="px-4 py-3 text-left">Kode PO &amp; Mitra</th>
                        <th class="px-4 py-3 text-left">Kanal &amp; Arah</th>
                        <th class="px-4 py-3 text-left">Ringkasan Pesan</th>
                        <th class="px-4 py-3 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8">
                    @forelse ($communications as $comm)
                        <tr class="hover:bg-[#F3ECE0]/60">
                            <td class="px-4 py-3 font-mono text-xs text-muted-mono whitespace-nowrap tabular-nums">
                                {{ $comm->sent_at?->translatedFormat('d M Y H:i') }}
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-mono text-xs font-bold text-ink">{{ $comm->supplierOrder?->po_code ?? '-' }}</p>
                                <p class="text-xs text-muted-mono">{{ $comm->supplier?->name }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-mono text-[11px] uppercase font-semibold px-2 py-0.5 rounded bg-sand text-ink">{{ $comm->channel }}</span>
                                <span class="block text-[11px] text-muted-mono mt-0.5">{{ $comm->direction === 'inbound_supplier' ? 'Balasan Mitra' : 'Kirim AI' }}</span>
                            </td>
                            <td class="px-4 py-3 text-xs text-ink max-w-md">
                                <p class="line-clamp-2 whitespace-pre-line">{{ $comm->message_body }}</p>
                                @if ($comm->supplierOrder?->pdf_storage_path)
                                    <a href="{{ asset('storage/'.$comm->supplierOrder->pdf_storage_path) }}" target="_blank" rel="noopener"
                                       class="inline-block mt-1 font-mono text-[11px] font-semibold text-burgundy hover:underline">
                                        Lihat PDF PO
                                    </a>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#FAF7F1] border border-[#241A15]/14 text-ink">
                                    {{ str_replace('_', ' ', $comm->delivery_status) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-muted-mono">
                                Belum ada korespondensi PO Agentic AI ke mitra pemasok. Jalankan analisa N-HiTS 30 hari untuk memicu evaluasi stok.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
