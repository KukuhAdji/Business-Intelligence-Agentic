@extends('layouts.app')

@section('title', 'Triase Kemitraan')
@section('header', 'Triase Kemitraan & Acara')

@section('content')
<div class="space-y-6">
    {{-- Header & Summary --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <p class="text-sm text-muted-mono">
                Evaluasi ajuan acara komunitas &amp; kemitraan dengan skor kecocokan, perbandingan keramaian tanggal, klarifikasi Tingkat 2, dan keputusan final Tingkat 3 (khusus Owner).
            </p>
        </div>
        <a href="{{ route('portal.kemitraan') }}" target="_blank"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand/60 text-xs font-semibold text-ink shrink-0 transition">
            Buka Form Publik ↗
        </a>
    </div>

    {{-- Status Filter Tabs --}}
    <div class="flex flex-wrap gap-2">
        @php
            $tabs = [
                'all' => ['label' => 'Semua', 'count' => $counts['all']],
                'clarification_pending' => ['label' => 'Perlu Klarifikasi (T2)', 'count' => $counts['clarification_pending']],
                'pending_decision' => ['label' => 'Menunggu Keputusan Owner (T3)', 'count' => $counts['pending_decision']],
                'approved' => ['label' => 'Disetujui', 'count' => $counts['approved']],
                'rejected' => ['label' => 'Ditolak', 'count' => $counts['rejected']],
            ];
        @endphp
        @foreach ($tabs as $key => $tab)
            <a href="{{ route('partnerships.index', ['status' => $key]) }}"
               class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-semibold border transition {{ $statusFilter === $key ? 'bg-burgundy text-[#F6F1E7] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/12 hover:bg-sand/50' }}">
                <span>{{ $tab['label'] }}</span>
                <span class="font-mono px-1.5 py-0.5 rounded-full text-[11px] tabular-nums {{ $statusFilter === $key ? 'bg-[#F6F1E7]/20 text-[#F6F1E7]' : 'bg-sand text-ink' }}">
                    {{ $tab['count'] }}
                </span>
            </a>
        @endforeach
    </div>

    {{-- Inquiries List --}}
    @if ($inquiries->isEmpty())
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-10 text-center text-sm text-muted-mono shadow-xs">
            Belum ada ajuan kemitraan pada filter status ini.
        </div>
    @else
        <div class="space-y-5">
            @foreach ($inquiries as $inq)
                @php
                    $score = (float) ($inq->fit_score ?? 0);
                    $scoreColor = $score >= 80 ? 'bg-emerald-500' : ($score >= 60 ? 'bg-amber-500' : 'bg-rose-500');
                    $dateKey = $inq->requested_date?->toDateString();
                    $crowd = $dateKey ? ($crowdProjections[$dateKey] ?? null) : null;
                    $params = is_array($inq->extracted_params) ? $inq->extracted_params : [];
                    $statusLabel = match ($inq->status) {
                        'new' => ['Baru Masuk', 'bg-stone-100 text-stone-700 border-stone-200'],
                        'clarification_pending' => ['Perlu Klarifikasi (Tier 2)', 'bg-amber-50 text-amber-800 border-amber-200'],
                        'pending_decision' => ['Menunggu Keputusan Final (Tier 3)', 'bg-purple-50 text-purple-800 border-purple-200'],
                        'approved' => ['Disetujui & Terjadwal', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                        'rejected' => ['Ditolak', 'bg-rose-50 text-rose-800 border-rose-200'],
                        default => [ucfirst($inq->status), 'bg-stone-100 text-stone-700 border-stone-200'],
                    };
                @endphp

                <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-6 shadow-xs space-y-5" x-data="{ showRejectModal: false }">
                    {{-- Top Header --}}
                    <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                        <div class="space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-sand text-ink tabular-nums">
                                    {{ $inq->inquiry_code }}
                                </span>
                                <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full border {{ $statusLabel[1] }}">
                                    {{ $statusLabel[0] }}
                                </span>
                                <span class="text-xs text-muted-mono">
                                    {{ $inq->event_type }}
                                </span>
                            </div>
                            <h3 class="font-serif text-xl font-semibold text-ink">{{ $inq->event_title }}</h3>
                            <p class="text-xs text-muted-mono">
                                Pengaju: <span class="font-semibold text-ink">{{ $inq->organization_name }}</span>
                                • PIC: {{ $inq->contact_name }} ({{ $inq->contact_phone }}{{ $inq->contact_email ? ' / '.$inq->contact_email : '' }})
                            </p>
                        </div>

                        {{-- Partnership Fit Score Bar --}}
                        <div class="w-full lg:w-64 bg-parchment rounded-xl p-3.5 border border-[#241A15]/10 shrink-0">
                            <div class="flex items-center justify-between text-xs mb-1.5">
                                <span class="font-semibold text-ink">Partnership Fit Score</span>
                                <span class="font-mono font-bold text-ink tabular-nums">{{ number_format($score, 1) }} / 100</span>
                            </div>
                            <div class="w-full h-2.5 rounded-full bg-sand overflow-hidden">
                                <div class="h-full rounded-full {{ $scoreColor }}" style="width: {{ min(100, max(0, $score)) }}%"></div>
                            </div>
                        </div>
                    </div>

                    {{-- Structured Extracted Parameters & Crowd Projection --}}
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                        <div class="lg:col-span-7 bg-parchment/80 rounded-xl p-4 border border-[#241A15]/10 space-y-2.5">
                            <p class="font-mono text-[11px] font-semibold uppercase tracking-wider text-muted-mono">Ekstraksi Parameter Terstruktur</p>
                            <p class="text-xs text-ink/85 leading-relaxed">{{ $inq->description }}</p>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 pt-1 text-xs">
                                <div class="bg-ivory rounded-lg p-2 border border-[#241A15]/10">
                                    <p class="text-[11px] text-muted-mono">Tanggal Acara</p>
                                    <p class="font-semibold text-ink tabular-nums">{{ $inq->requested_date?->translatedFormat('d M Y') ?? '-' }}</p>
                                </div>
                                <div class="bg-ivory rounded-lg p-2 border border-[#241A15]/10">
                                    <p class="text-[11px] text-muted-mono">Estimasi Peserta</p>
                                    <p class="font-semibold text-ink tabular-nums">{{ $inq->guests_estimate ?? '-' }} orang</p>
                                </div>
                                <div class="bg-ivory rounded-lg p-2 border border-[#241A15]/10">
                                    <p class="text-[11px] text-muted-mono">Anggaran</p>
                                    <p class="font-mono font-semibold text-ink tabular-nums">{{ $inq->budget_idr ? 'Rp '.number_format($inq->budget_idr, 0, ',', '.') : '-' }}</p>
                                </div>
                                @if (!empty($params['recommended_area']) || !empty($params['area_preferred']) || !empty($params['space_needs']))
                                    <div class="bg-white rounded-lg p-2 border border-stone-200/70 col-span-2 sm:col-span-3">
                                        <p class="text-[11px] text-stone-500">Rekomendasi / Kebutuhan Ruang</p>
                                        <p class="font-semibold text-stone-900">
                                            {{ $params['recommended_area'] ?? $params['area_preferred'] ?? $params['space_needs'] }}
                                            @if (!empty($params['revenue_share_scheme']))
                                                • Skema: {{ $params['revenue_share_scheme'] }}
                                            @endif
                                        </p>
                                    </div>
                                @endif
                                @if (!empty($params['locked_booking_code']))
                                    <div class="bg-emerald-50 rounded-lg p-2 border border-emerald-200 col-span-2 sm:col-span-3">
                                        <p class="text-[11px] text-emerald-700 font-semibold">
                                            Ruang Terkunci: Kode Booking {{ $params['locked_booking_code'] }}
                                        </p>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Crowd Projection Comparison --}}
                        <div class="lg:col-span-5 bg-white rounded-xl p-4 border border-stone-200 space-y-2.5">
                            <p class="text-xs font-bold uppercase tracking-wider text-espresso-800">Proyeksi Keramaian Tanggal Ini</p>
                            @if ($crowd)
                                <div class="flex items-center justify-between">
                                    <span class="text-xs text-stone-600">Tingkat Keramaian</span>
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $crowd['badge_color'] === 'amber' ? 'bg-amber-100 text-amber-800' : ($crowd['badge_color'] === 'emerald' ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-100 text-stone-700') }}">
                                        {{ $crowd['level'] }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-stone-600">Proyeksi Omzet (Q50)</span>
                                    <span class="font-semibold text-stone-900">
                                        {{ $crowd['q50_revenue_idr'] ? 'Rp '.number_format($crowd['q50_revenue_idr'], 0, ',', '.') : 'Belum ada run peramalan' }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-stone-600">Reservasi Aktif di Tanggal Ini</span>
                                    <span class="font-semibold text-stone-900">{{ $crowd['existing_reservations'] }} reservasi</span>
                                </div>
                            @else
                                <p class="text-xs text-stone-500">Tanggal acara belum ditentukan.</p>
                            @endif
                        </div>
                    </div>

                    {{-- Tier 2: Clarification Draft (Store Manager / Owner) --}}
                    @if (in_array($inq->status, ['new', 'clarification_pending'], true))
                        <form method="POST" action="{{ route('partnerships.clarification', $inq) }}"
                              class="bg-amber-50/60 rounded-xl p-4 border border-amber-200 space-y-3">
                            @csrf
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-bold text-amber-950">Draf Balasan Klarifikasi (Tingkat 2 — Store Manager / Owner)</p>
                                <span class="text-[11px] text-amber-800">Persetujuan 1 klik</span>
                            </div>
                            <textarea name="draft_reply" rows="3" required
                                      class="w-full rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs text-stone-800 focus:outline-none focus:ring-2 focus:ring-amber-500/40">{{ old('draft_reply', $inq->draft_reply) }}</textarea>
                            <div class="flex justify-end">
                                <button type="submit"
                                        class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-espresso-950 text-xs font-bold transition cursor-pointer">
                                    Setujui & Kirim Klarifikasi (Lanjut ke Owner)
                                </button>
                            </div>
                        </form>
                    @endif

                    {{-- Tier 3: Final Decision & Room Lock (Owner ONLY) --}}
                    @if (in_array($inq->status, ['clarification_pending', 'pending_decision'], true))
                        <div class="bg-stone-50 rounded-xl p-4 border border-stone-200 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-bold text-espresso-900">Keputusan Final Kerja Sama & Penguncian Ruang (Tingkat 3 — Khusus Owner)</p>
                                @if (! $isOwner)
                                    <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[11px] font-semibold">
                                        Dikunci: Hanya Owner
                                    </span>
                                @endif
                            </div>

                            @if ($isOwner)
                                <form method="POST" action="{{ route('partnerships.decide', $inq) }}" class="space-y-3" x-data="{ lockRoom: true }">
                                    @csrf
                                    <input type="hidden" name="decision" value="approve">

                                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-stone-700 cursor-pointer">
                                        <input type="checkbox" name="lock_room" value="1" x-model="lockRoom" class="rounded border-stone-300 text-espresso-900">
                                        <span>Kunci jadwal ruang otomatis pada tanggal {{ $inq->requested_date?->translatedFormat('d M Y') ?? '-' }}</span>
                                    </label>

                                    <div x-show="lockRoom" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-stone-600 mb-1">Pilih Ruang / Meja</label>
                                            <select name="table_id" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                                                @foreach ($tables as $tbl)
                                                    <option value="{{ $tbl->id }}" @selected($tbl->code === 'MC-02')>
                                                        {{ $tbl->code }} — {{ $tbl->name }} ({{ $tbl->capacity }} org)
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-stone-600 mb-1">Jam Mulai</label>
                                            <input type="time" name="start_hour" value="18:00" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-stone-600 mb-1">Jam Selesai</label>
                                            <input type="time" name="end_hour" value="21:00" class="w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-xs">
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                                        <button type="button" @click="showRejectModal = true"
                                                class="px-4 py-2 rounded-xl border border-rose-300 bg-white hover:bg-rose-50 text-rose-700 text-xs font-semibold transition cursor-pointer">
                                            Tolak Kemitraan
                                        </button>
                                        <button type="submit"
                                                class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition cursor-pointer">
                                            Setujui Final & Kunci Jadwal
                                        </button>
                                    </div>
                                </form>

                                {{-- Reject Form Modal --}}
                                <div x-show="showRejectModal" x-cloak class="mt-3 p-4 rounded-xl bg-rose-50 border border-rose-200 space-y-2.5">
                                    <form method="POST" action="{{ route('partnerships.decide', $inq) }}" class="space-y-2.5">
                                        @csrf
                                        <input type="hidden" name="decision" value="reject">
                                        <label class="block text-xs font-semibold text-rose-900">Alasan Penolakan (Disimpan ke Memori AI)</label>
                                        <textarea name="rejection_reason" rows="2" required
                                                  placeholder="Contoh: Tanggal bertepatan dengan jadwal full-booking akhir pekan dan kapasitas audio-visual tidak mencukupi."
                                                  class="w-full rounded-xl border border-rose-300 bg-white px-3 py-2 text-xs"></textarea>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" @click="showRejectModal = false" class="px-3 py-1.5 rounded-lg text-xs text-stone-600 hover:bg-white">Batal</button>
                                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold cursor-pointer">Konfirmasi Tolak</button>
                                        </div>
                                    </form>
                                </div>
                            @else
                                <p class="text-xs text-stone-600">
                                    Anda masuk sebagai <span class="font-semibold">Store Manager</span>. Anda dapat mengirim klarifikasi Tingkat 2 di atas, sedangkan persetujuan final & penguncian ruang (Tingkat 3) hanya dapat dieksekusi oleh Owner.
                                </p>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
