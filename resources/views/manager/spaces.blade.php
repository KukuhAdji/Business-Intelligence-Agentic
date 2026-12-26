@extends('layouts.app')

@section('title', 'Operasional Ruang & Okupansi')
@section('header', 'Operasional Ruang & Matriks Okupansi Harian')

@section('content')
<div class="space-y-6">
    <div class="rounded-2xl bg-[#FAF7F1] border border-[#241A15]/12 px-5 py-3.5 text-xs text-ink leading-relaxed">
        Pemesanan ruang yang tersedia langsung dicatat AI Agentic tanpa persetujuan manual dan menunggu konfirmasi email pengunjung selama 10 menit (terhapus otomatis jika melewati batas waktu). Manager dan Pemilik tetap dapat membatalkan pemesanan kapan saja melalui tombol <strong>Batal</strong>.
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('manager.spaces.index') }}"
          class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs flex flex-wrap items-end gap-3">
        <div>
            <label for="sp_date" class="block text-xs font-semibold text-ink mb-1">Tanggal</label>
            <input id="sp_date" type="date" name="date" value="{{ $dateFilter }}"
                   class="min-h-11 rounded-xl border border-[#241A15]/20 bg-white text-ink px-3 py-2 text-xs">
        </div>
        <div>
            <label for="sp_status" class="block text-xs font-semibold text-ink mb-1">Status Booking</label>
            <select id="sp_status" name="status" class="min-h-11 rounded-xl border border-[#241A15]/20 bg-white text-ink px-3 py-2 text-xs">
                <option value="all" @selected($statusFilter === 'all')>Semua ({{ $counts['all'] }})</option>
                <option value="awaiting_confirmation" @selected($statusFilter === 'awaiting_confirmation')>Menunggu Konfirmasi Email ({{ $counts['awaiting_confirmation'] }})</option>
                <option value="confirmed" @selected($statusFilter === 'confirmed')>Terkonfirmasi ({{ $counts['confirmed'] }})</option>
                <option value="completed" @selected($statusFilter === 'completed')>Sudah Check-In ({{ $counts['completed'] }})</option>
                <option value="cancelled" @selected($statusFilter === 'cancelled')>Dibatalkan ({{ $counts['cancelled'] }})</option>
            </select>
        </div>
        <div>
            <label for="sp_area" class="block text-xs font-semibold text-ink mb-1">Zona Ruang</label>
            <select id="sp_area" name="area" class="min-h-11 rounded-xl border border-[#241A15]/20 bg-white text-ink px-3 py-2 text-xs">
                <option value="all" @selected($areaFilter === 'all')>Semua Zona</option>
                <option value="indoor" @selected($areaFilter === 'indoor')>Indoor AC</option>
                <option value="outdoor" @selected($areaFilter === 'outdoor')>Outdoor Teras</option>
                <option value="meeting_corner" @selected($areaFilter === 'meeting_corner')>Meeting Corner &amp; VIP</option>
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                Terapkan Filter
            </button>
            <a href="{{ route('manager.spaces.index') }}" class="min-h-11 inline-flex items-center px-3.5 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink">
                Reset
            </a>
        </div>
    </form>

    {{-- OccupancyHeatmapGrid --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">
                    Matriks Okupansi Ruang ({{ \Carbon\Carbon::parse($occupancyDateStr)->translatedFormat('d M Y') }})
                </h2>
                <p class="text-xs text-muted-mono">Angka di dalam sel menunjukkan jumlah tamu yang menempati slot jam tersebut (08.00-22.00 WIB).</p>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-[#FAF7F1] border border-[#241A15]/20"></span> Kosong</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-[#065F46]"></span> Terkonfirmasi</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-[#92400E]"></span> Menunggu Email</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-burgundy"></span> Check-In</span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse min-w-[780px]">
                <thead>
                    <tr class="border-b border-[#241A15]/14 font-mono text-[10px] text-muted-mono">
                        <th class="text-left py-2 pr-3 font-semibold w-48">Meja / Ruang</th>
                        @foreach ($hours as $h)
                            <th class="text-center py-2 px-1 font-medium">{{ sprintf('%02d', $h) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8">
                    @foreach ($tables as $t)
                        <tr>
                            <td class="py-2 pr-3 font-medium text-ink whitespace-nowrap">
                                <span class="font-mono font-bold">{{ $t->code }}</span>
                                <span class="text-muted-mono">({{ $t->capacity }} org)</span>
                            </td>
                            @foreach ($hours as $h)
                                @php
                                    $slot = $occupancyMatrix[$t->id][$h] ?? null;
                                    $cellClass = 'bg-[#FAF7F1] border-[#241A15]/12 text-muted-mono';
                                    $title = 'Kosong';
                                    if ($slot) {
                                        $title = "{$slot->booking_code}: {$slot->customer_name} ({$slot->party_size} org · {$slot->status})";
                                        $cellClass = match ($slot->status) {
                                            'confirmed' => 'bg-[#065F46] border-[#065F46] text-white',
                                            'completed' => 'bg-burgundy border-burgundy text-[#FAF7F1]',
                                            default => 'bg-[#92400E] border-[#92400E] text-white',
                                        };
                                    }
                                @endphp
                                <td class="p-0.5">
                                    <div title="{{ $title }}"
                                         class="h-7 rounded border {{ $cellClass }} flex items-center justify-center font-mono text-[10px] font-bold tabular-nums">
                                        {{ $slot ? $slot->party_size : '' }}
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Reservations List with Check-In & Cancel Controls (Manager & Owner) --}}
    <section class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-[#241A15]/10">
            <h2 class="font-serif text-xl font-semibold text-ink">
                Daftar Booking Ruang (<span class="font-mono tabular-nums">{{ $reservations->count() }}</span>)
            </h2>
        </div>

        @if ($reservations->isEmpty())
            <div class="p-8 text-center text-sm text-muted-mono">
                Tidak ada jadwal booking sesuai filter saat ini.
            </div>
        @else
            <div class="divide-y divide-[#241A15]/10">
                @foreach ($reservations as $res)
                    @php
                        $badge = match ($res->status) {
                            'confirmed' => ['Terkonfirmasi', 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]'],
                            'completed' => ['Check-In Selesai', 'bg-sand text-ink border-[#241A15]/15'],
                            'awaiting_confirmation' => ['Menunggu Konfirmasi Email', 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]'],
                            'pending_approval' => ['Menunggu Konfirmasi', 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]'],
                            'escalated' => ['Eskalasi Khusus', 'bg-[#FFF1F2] text-[#9F1239] border-[#FECDD3]'],
                            default => ['Dibatalkan', 'bg-[#FFF1F2] text-[#9F1239] border-[#FECDD3]'],
                        };
                        $isCancellable = in_array($res->status, ['awaiting_confirmation', 'confirmed', 'pending_approval', 'escalated'], true);
                    @endphp
                    <div class="p-5 space-y-3" x-data="{ showCancel: false }">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                            <div class="space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-sand text-ink">{{ $res->booking_code }}</span>
                                    <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full border {{ $badge[1] }}">{{ $badge[0] }}</span>
                                    @if ($res->is_vip)
                                        <span class="font-mono text-[10px] font-bold px-2 py-0.5 rounded bg-[#241A15] text-[#F6F1E7]">VIP</span>
                                    @endif
                                </div>
                                <p class="text-sm font-semibold text-ink">
                                    {{ $res->customer_name }}
                                    <span class="font-normal text-muted-mono">
                                        ({{ $res->customer_email ?: $res->contact }}@if($res->customer_email && $res->contact && $res->contact !== $res->customer_email) &middot; {{ $res->contact }}@endif)
                                    </span>
                                </p>
                                <p class="font-mono text-xs text-muted-mono tabular-nums">
                                    {{ $res->start_time->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }}-{{ $res->end_time->timezone(config('app.timezone', 'Asia/Jakarta'))->format('H:i') }} WIB
                                    &middot; {{ $res->table?->code }} ({{ $res->table?->name }}) &middot; {{ $res->party_size }} orang
                                </p>
                                @if ($res->status === 'awaiting_confirmation' && $res->confirmation_expires_at)
                                    <p class="text-xs font-medium text-[#92400E]">
                                        Batas konfirmasi email: <span class="font-mono">{{ $res->confirmation_expires_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB</span> (terhapus otomatis jika lewat).
                                    </p>
                                @elseif ($res->confirmed_at)
                                    <p class="text-xs text-[#065F46]">
                                        Dikonfirmasi pada <span class="font-mono">{{ $res->confirmed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB</span>
                                    </p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                @if ($res->status === 'confirmed')
                                    <form method="POST" action="{{ route('manager.spaces.check-in', $res) }}">
                                        @csrf
                                        <button type="submit" class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold transition-colors">
                                            Konfirmasi Kehadiran (Check-In)
                                        </button>
                                    </form>
                                @endif

                                @if ($isCancellable)
                                    <button type="button" @click="showCancel = !showCancel"
                                            class="min-h-11 px-4 rounded-xl border border-[#FECDD3] bg-[#FFF1F2] hover:bg-rose-100 text-[#9F1239] text-xs font-semibold transition-colors">
                                        Batal
                                    </button>
                                @endif
                            </div>
                        </div>

                        @if ($isCancellable)
                            <div x-show="showCancel" x-cloak class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] p-3.5">
                                <form method="POST" action="{{ route('manager.spaces.reject', $res) }}" class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                                    @csrf
                                    <label for="cancel-reason-{{ $res->id }}" class="sr-only">Alasan pembatalan booking</label>
                                    <input id="cancel-reason-{{ $res->id }}" type="text" name="rejection_reason" required minlength="5"
                                           value="Dibatalkan oleh tim operasional BRISE"
                                           placeholder="Tuliskan alasan pembatalan (min. 5 karakter)"
                                           class="flex-1 min-h-11 rounded-xl border border-[#FECDD3] bg-white px-3 py-2 text-xs text-ink">
                                    <div class="flex items-center gap-2 shrink-0">
                                        <button type="button" @click="showCancel = false"
                                                class="min-h-11 px-3 rounded-xl text-xs font-medium text-muted-mono hover:text-ink">
                                            Tutup
                                        </button>
                                        <button type="submit"
                                                class="min-h-11 px-4 rounded-xl bg-[#9F1239] hover:bg-rose-900 text-white text-xs font-semibold">
                                            Konfirmasi Pembatalan
                                        </button>
                                    </div>
                                </form>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
