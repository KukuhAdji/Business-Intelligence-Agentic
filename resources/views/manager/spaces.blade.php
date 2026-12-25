@extends('layouts.app')

@section('title', 'Operasional Ruang & Okupansi')
@section('header', 'Operasional Ruang & Matriks Okupansi Harian')

@section('content')
<div class="space-y-6">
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
                <option value="pending_approval" @selected($statusFilter === 'pending_approval')>Menunggu Konfirmasi ({{ $counts['pending_approval'] }})</option>
                <option value="escalated" @selected($statusFilter === 'escalated')>Eskalasi Khusus ({{ $counts['escalated'] }})</option>
                <option value="confirmed" @selected($statusFilter === 'confirmed')>Terkonfirmasi ({{ $counts['confirmed'] }})</option>
                <option value="completed" @selected($statusFilter === 'completed')>Sudah Check-In ({{ $counts['completed'] }})</option>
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
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-[#92400E]"></span> Menunggu</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-burgundy"></span> Eskalasi / Check-In</span>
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
                                            'completed', 'escalated' => 'bg-burgundy border-burgundy text-[#FAF7F1]',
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

    {{-- Reservations List with Check-In & Confirmation Controls --}}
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
                            'pending_approval' => ['Menunggu Konfirmasi', 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]'],
                            'escalated' => ['Eskalasi Khusus', 'bg-[#FFF1F2] text-[#9F1239] border-[#FECDD3]'],
                            default => ['Dibatalkan', 'bg-[#FFF1F2] text-[#9F1239] border-[#FECDD3]'],
                        };
                    @endphp
                    <div class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4" x-data="{ showReject: false }">
                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-sand text-ink">{{ $res->booking_code }}</span>
                                <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full border {{ $badge[1] }}">{{ $badge[0] }}</span>
                                @if ($res->is_vip)
                                    <span class="font-mono text-[10px] font-bold px-2 py-0.5 rounded bg-[#241A15] text-[#F6F1E7]">VIP</span>
                                @endif
                            </div>
                            <p class="text-sm font-semibold text-ink">
                                {{ $res->customer_name }} <span class="font-normal text-muted-mono">({{ $res->contact }})</span>
                            </p>
                            <p class="font-mono text-xs text-muted-mono tabular-nums">
                                {{ $res->start_time->translatedFormat('d M Y, H:i') }}-{{ $res->end_time->format('H:i') }} WIB
                                &middot; {{ $res->table?->code }} ({{ $res->table?->name }}) &middot; {{ $res->party_size }} orang
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            @if (in_array($res->status, ['pending_approval', 'escalated'], true))
                                <form method="POST" action="{{ route('manager.spaces.confirm', $res) }}">
                                    @csrf
                                    <button type="submit" class="min-h-11 px-4 rounded-xl bg-[#065F46] hover:bg-emerald-900 text-white text-xs font-semibold">
                                        Konfirmasi Booking
                                    </button>
                                </form>
                                <button type="button" @click="showReject = !showReject"
                                        class="min-h-11 px-3.5 rounded-xl border border-[#FECDD3] bg-[#FFF1F2] text-[#9F1239] text-xs font-semibold">
                                    Tolak
                                </button>
                            @elseif ($res->status === 'confirmed')
                                <form method="POST" action="{{ route('manager.spaces.check-in', $res) }}">
                                    @csrf
                                    <button type="submit" class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                                        Konfirmasi Kehadiran (Check-In)
                                    </button>
                                </form>
                            @endif
                        </div>

                        <div x-show="showReject" x-cloak class="w-full lg:w-auto">
                            <form method="POST" action="{{ route('manager.spaces.reject', $res) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <input type="text" name="rejection_reason" required minlength="5"
                                       placeholder="Alasan pembatalan (min. 5 karakter)"
                                       class="min-h-10 rounded-xl border border-[#FECDD3] bg-white px-3 py-1.5 text-xs w-64">
                                <button type="submit" class="min-h-10 px-4 rounded-xl bg-[#9F1239] text-white text-xs font-semibold">
                                    Simpan Penolakan
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
