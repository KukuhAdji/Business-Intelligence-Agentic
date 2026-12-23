@extends('layouts.app')

@section('title', 'Reservasi & Okupansi Meja')
@section('header', 'Kalender & Daftar Reservasi Meja')

@section('content')
<div class="space-y-6">
    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('reservations.index') }}"
          class="bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs flex flex-wrap items-end gap-3">
        <div>
            <label for="date" class="block text-[11px] font-semibold text-muted-mono mb-1">Tanggal</label>
            <input type="date" id="date" name="date" value="{{ $dateFilter }}"
                   class="rounded-xl border border-[#241A15]/20 bg-white text-ink px-3 py-2 text-xs">
        </div>
        <div>
            <label for="status" class="block text-[11px] font-semibold text-muted-mono mb-1">Status</label>
            <select id="status" name="status" class="rounded-xl border border-[#241A15]/20 px-3 py-2 text-xs bg-white text-ink">
                <option value="all" @selected($statusFilter === 'all')>Semua ({{ $counts['all'] }})</option>
                <option value="pending_approval" @selected($statusFilter === 'pending_approval')>Menunggu Persetujuan ({{ $counts['pending_approval'] }})</option>
                <option value="escalated" @selected($statusFilter === 'escalated')>Eskalasi ({{ $counts['escalated'] }})</option>
                <option value="confirmed" @selected($statusFilter === 'confirmed')>Terkonfirmasi ({{ $counts['confirmed'] }})</option>
                <option value="cancelled" @selected($statusFilter === 'cancelled')>Dibatalkan ({{ $counts['cancelled'] }})</option>
            </select>
        </div>
        <div>
            <label for="table_id" class="block text-[11px] font-semibold text-muted-mono mb-1">Meja / Ruang</label>
            <select id="table_id" name="table_id" class="rounded-xl border border-[#241A15]/20 px-3 py-2 text-xs bg-white text-ink">
                <option value="all">Semua Meja</option>
                @foreach ($tables as $t)
                    <option value="{{ $t->id }}" @selected((string) $tableFilter === (string) $t->id)>
                        {{ $t->code }} — {{ $t->name }} ({{ $t->capacity }} org)
                    </option>
                @endforeach
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="px-4 py-2 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-xs font-semibold cursor-pointer transition">
                Terapkan Filter
            </button>
            <a href="{{ route('reservations.index') }}" class="px-3 py-2 rounded-xl border border-[#241A15]/20 bg-ivory text-xs font-medium text-ink hover:bg-sand/60 transition">
                Reset
            </a>
        </div>
        <div class="ml-auto">
            <a href="{{ route('portal.reservasi') }}" target="_blank"
               class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-[#241A15]/20 bg-parchment hover:bg-sand text-xs font-semibold text-ink transition">
                Portal Reservasi Publik ↗
            </a>
        </div>
    </form>

    {{-- Visual Slot Occupancy Grid per Table --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-lg font-semibold text-ink">
                    Visualisasi Okupansi Slot Meja ({{ \Carbon\Carbon::parse($occupancyDateStr)->translatedFormat('d M Y') }})
                </h2>
                <p class="text-xs text-muted-mono">Deteksi kepadatan per jam (08.00–21.00 WIB). Klik/gunakan filter tanggal untuk melihat hari lain.</p>
            </div>
            <div class="flex items-center gap-3 text-[11px]">
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-stone-100 border border-stone-200"></span> Kosong</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-emerald-500"></span> Terkonfirmasi</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-amber-400"></span> Menunggu</span>
                <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-purple-600"></span> Eskalasi</span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse min-w-[780px]">
                <thead>
                    <tr class="border-b border-stone-200 text-stone-500">
                        <th class="text-left py-2 pr-3 font-semibold w-48">Meja (Kapasitas)</th>
                        @foreach ($hours as $h)
                            <th class="text-center py-2 px-1 font-medium">{{ sprintf('%02d', $h) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @foreach ($tables as $t)
                        <tr>
                            <td class="py-2 pr-3 font-medium text-espresso-900 whitespace-nowrap">
                                <span class="font-mono font-bold">{{ $t->code }}</span>
                                <span class="text-stone-500">({{ $t->capacity }} org)</span>
                            </td>
                            @foreach ($hours as $h)
                                @php
                                    $slotBooking = $occupancyMatrix[$t->id][$h] ?? null;
                                    $cellClass = 'bg-stone-100 border-stone-200/80';
                                    $title = 'Kosong';
                                    if ($slotBooking) {
                                        $title = "{$slotBooking->booking_code}: {$slotBooking->customer_name} ({$slotBooking->party_size} org)";
                                        $cellClass = match ($slotBooking->status) {
                                            'confirmed' => 'bg-emerald-500 border-emerald-600 text-white',
                                            'escalated' => 'bg-purple-600 border-purple-700 text-white',
                                            default => 'bg-amber-400 border-amber-500 text-espresso-950',
                                        };
                                    }
                                @endphp
                                <td class="p-0.5">
                                    <div title="{{ $title }}"
                                         class="h-6 rounded border {{ $cellClass }} flex items-center justify-center text-[10px] font-bold">
                                        {{ $slotBooking ? $slotBooking->party_size : '' }}
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Reservations Table with Quick Actions --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="px-5 py-4 border-b border-[#241A15]/10 flex items-center justify-between">
            <h2 class="font-serif text-lg font-semibold text-ink">Daftar Reservasi (<span class="font-mono tabular-nums">{{ $reservations->count() }}</span>)</h2>
        </div>

        @if ($reservations->isEmpty())
            <div class="p-8 text-center text-sm text-muted-mono">
                Tidak ada reservasi yang sesuai dengan filter saat ini.
            </div>
        @else
            <div class="divide-y divide-[#241A15]/10">
                @foreach ($reservations as $res)
                    @php
                        $badge = match ($res->status) {
                            'confirmed' => ['Terkonfirmasi', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                            'pending_approval' => ['Menunggu Persetujuan', 'bg-amber-50 text-amber-800 border-amber-200'],
                            'escalated' => ['Eskalasi Store Manager', 'bg-purple-50 text-purple-800 border-purple-200'],
                            'cancelled' => ['Dibatalkan', 'bg-rose-50 text-rose-800 border-rose-200'],
                            default => [ucfirst($res->status), 'bg-stone-100 text-stone-700 border-stone-200'],
                        };
                    @endphp
                    <div class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 hover:bg-parchment/40 transition-colors" x-data="{ showReject: false }">
                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-sand text-ink tabular-nums">
                                    {{ $res->booking_code }}
                                </span>
                                <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full border {{ $badge[1] }}">
                                    {{ $badge[0] }}
                                </span>
                                <span class="text-xs font-semibold px-2 py-0.5 rounded bg-parchment text-ink border border-[#241A15]/10">
                                    Tingkat {{ $res->tier }}
                                </span>
                                @if ($res->is_vip)
                                    <span class="text-xs font-bold px-2 py-0.5 rounded bg-amber-400 text-[#241A15]">VIP</span>
                                @endif
                            </div>

                            <p class="text-sm font-bold text-ink">
                                {{ $res->customer_name }}
                                <span class="font-normal text-muted-mono">({{ $res->contact }})</span>
                            </p>

                            <p class="text-xs text-muted-mono">
                                <span class="font-semibold text-ink tabular-nums">{{ $res->start_time->translatedFormat('d M Y, H:i') }}–{{ $res->end_time->format('H:i') }} WIB</span>
                                • Meja: <span class="font-mono font-semibold text-ink">{{ $res->table?->code ?? '-' }}</span> ({{ $res->table?->name ?? '-' }})
                                • <span class="tabular-nums">{{ $res->party_size }}</span> orang
                            </p>

                            @if ($res->notes)
                                <p class="text-xs text-stone-500 italic">{{ $res->notes }}</p>
                            @endif
                        </div>

                        {{-- Quick Actions --}}
                        @if (in_array($res->status, ['pending_approval', 'escalated'], true))
                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <form method="POST" action="{{ route('reservations.confirm', $res) }}">
                                    @csrf
                                    <button type="submit"
                                            class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition cursor-pointer">
                                        Konfirmasi
                                    </button>
                                </form>

                                @if ($res->status !== 'escalated')
                                    <form method="POST" action="{{ route('reservations.escalate', $res) }}">
                                        @csrf
                                        <button type="submit"
                                                class="px-3.5 py-2 rounded-xl bg-purple-600 hover:bg-purple-500 text-white text-xs font-semibold transition cursor-pointer">
                                            Eskalasi
                                        </button>
                                    </form>
                                @endif

                                <button type="button" @click="showReject = !showReject"
                                        class="px-3.5 py-2 rounded-xl border border-rose-300 text-rose-700 hover:bg-rose-50 text-xs font-semibold transition cursor-pointer">
                                    Tolak
                                </button>
                            </div>
                        @endif

                        {{-- Inline Reject Box --}}
                        <div x-show="showReject" x-cloak class="w-full lg:w-auto mt-2 lg:mt-0">
                            <form method="POST" action="{{ route('reservations.reject', $res) }}" class="flex items-center gap-2">
                                @csrf
                                <input type="text" name="rejection_reason" required minlength="5"
                                       placeholder="Alasan penolakan (min 5 karakter)..."
                                       class="rounded-xl border border-rose-300 px-3 py-1.5 text-xs w-64">
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-semibold cursor-pointer">
                                    Kirim
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
