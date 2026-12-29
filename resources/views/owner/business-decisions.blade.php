@extends('layouts.app')

@section('title', 'Keputusan Bisnis & Guardrail AI')
@section('header', 'Keputusan Kerja Sama Bisnis & Kebijakan Guardrail AI')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    {{-- Left Column (7/12): Strategic Business Partnership Decisions (Tier 3 Owner Only) --}}
    <section class="lg:col-span-7 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-xl font-semibold text-ink">Keputusan Kerja Sama Bisnis (Tier 3)</h2>
                <p class="text-xs text-muted-mono">Tinjau proposal Sponsorship, Mitra Supplier, Investor, dan Open Tenant beserta skor evaluasi awal sebelum menyetujui.</p>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @foreach ([
                    'all' => 'Semua ('.$counts['all'].')',
                    'pending_decision' => 'Menunggu Pemilik ('.$counts['pending'].')',
                    'approved_awaiting_confirmation' => 'Menunggu Mitra 2x24j ('.$counts['awaiting_partner'].')',
                    'confirmed' => 'Terkonfirmasi ('.$counts['confirmed'].')',
                    'expired' => 'Kedaluwarsa ('.$counts['expired'].')',
                    'rejected' => 'Ditolak ('.$counts['rejected'].')',
                ] as $k => $lbl)
                    <a href="{{ route('owner.decisions.index', ['status' => $k]) }}"
                       class="min-h-11 inline-flex items-center px-3 rounded-lg text-xs font-semibold border {{ $statusFilter === $k ? 'bg-burgundy text-[#FAF7F1] border-burgundy' : 'bg-ivory text-ink border-[#241A15]/14 hover:bg-sand/60' }}">
                        {{ $lbl }}
                    </a>
                @endforeach
            </div>
        </div>

        @forelse ($inquiries as $inq)
            @php
                $score = (float) ($inq->fit_score ?? 0);
                $barClass = $score >= 80 ? 'bg-[#065F46]' : ($score >= 60 ? 'bg-[#92400E]' : 'bg-[#9F1239]');
                $dateKey = $inq->requested_date?->toDateString();
                $crowd = $dateKey ? ($crowdProjections[$dateKey] ?? null) : null;
                $params = is_array($inq->extracted_params) ? $inq->extracted_params : [];
                $bizDetails = $inq->businessDetails();
                $bizLabelMap = [
                    'sponsorship_tier' => 'Paket Sponsorship',
                    'brand_benefit' => 'Benefit Brand',
                    'target_audience' => 'Target Audiens',
                    'supply_category' => 'Kategori Pasok',
                    'unit_price_range' => 'Kisaran Harga',
                    'moq_and_capacity' => 'MOQ & Kapasitas',
                    'lead_time_days' => 'Lead Time (hari)',
                    'investment_scheme' => 'Skema Investasi',
                    'expected_roi' => 'Ekspektasi ROI',
                    'investor_background' => 'Profil Investor',
                    'tenant_product_type' => 'Produk Tenant',
                    'booth_size_needs' => 'Ukuran Booth / Listrik',
                    'operational_hours' => 'Jam Operasional',
                ];
                $statusBadge = match ($inq->status) {
                    'confirmed', 'approved' => ['Terkonfirmasi Mitra', 'bg-[#ECFDF5] text-[#065F46]'],
                    'approved_awaiting_confirmation' => ['Disetujui · Menunggu Mitra (2x24 Jam)', 'bg-[#FFFBEB] text-[#92400E]'],
                    'expired' => ['Kedaluwarsa (>2x24 Jam)', 'bg-sand text-muted-mono'],
                    'rejected' => ['Ditolak', 'bg-[#FFF1F2] text-[#9F1239]'],
                    default => ['Menunggu Konfirmasi Pemilik', 'bg-[#FFFBEB] text-[#92400E]'],
                };
            @endphp
            <article class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-4" x-data="{ showReject: false }">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold px-2.5 py-0.5 rounded-lg bg-sand text-ink">{{ $inq->inquiry_code }}</span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $inq->partnershipTypeBadgeClass() }}">
                                {{ $inq->partnershipTypeLabel() }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $statusBadge[1] }}">
                                {{ $statusBadge[0] }}
                            </span>
                        </div>
                        <h3 class="font-serif text-xl font-semibold text-ink">{{ $inq->event_title }}</h3>
                        <p class="text-xs text-muted-mono">
                            {{ $inq->organization_name }} &middot; PIC: {{ $inq->contact_name }} ({{ $inq->contact_phone }})@if($inq->contact_email) &middot; <span class="font-mono">{{ $inq->contact_email }}</span>@endif
                        </p>
                    </div>
                    <div class="w-full sm:w-44 bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                        <div class="flex items-center justify-between text-[11px] mb-1">
                            <span class="text-muted-mono">Fit Score</span>
                            <span class="font-mono font-bold text-ink tabular-nums">{{ number_format($score, 1) }}/100</span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-sand overflow-hidden">
                            <div class="h-full rounded-full {{ $barClass }}" style="width: {{ min(100, max(0, $score)) }}%"></div>
                        </div>
                    </div>
                </div>

                <p class="text-xs text-ink/85 leading-relaxed">{{ $inq->description }}</p>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 text-xs">
                    <div class="bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                        <p class="text-muted-mono">{{ $inq->budgetLabel() }}</p>
                        <p class="font-mono font-semibold text-ink mt-0.5">{{ $inq->budget_idr ? 'Rp '.number_format($inq->budget_idr, 0, ',', '.') : '-' }}</p>
                    </div>
                    <div class="bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10">
                        <p class="text-muted-mono">Target Mulai / Durasi</p>
                        <p class="font-mono font-semibold text-ink mt-0.5">
                            {{ $inq->requested_date?->translatedFormat('d M Y') ?? 'Fleksibel' }}@if($inq->businessParam('partnership_duration')) &middot; {{ $inq->businessParam('partnership_duration') }}@endif
                        </p>
                    </div>
                    <div class="bg-[#FAF7F1] rounded-xl p-3 border border-[#241A15]/10 col-span-2 sm:col-span-1">
                        <p class="text-muted-mono">{{ $inq->event_type === 'open_tenant' && $crowd ? 'Proyeksi Keramaian' : 'Skema / Termin' }}</p>
                        <p class="font-semibold text-ink mt-0.5">
                            @if ($inq->event_type === 'open_tenant' && $crowd)
                                {{ $crowd['level'] }}
                            @else
                                {{ $inq->businessParam('revenue_share_scheme') ?: ($crowd['level'] ?? 'Menunggu diskusi') }}
                            @endif
                        </p>
                    </div>
                </div>

                @if ($bizDetails !== [])
                    <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/10 p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                        @foreach ($bizDetails as $detailKey => $detailVal)
                            <div>
                                <span class="text-muted-mono">{{ $bizLabelMap[$detailKey] ?? ucfirst(str_replace('_', ' ', $detailKey)) }}:</span>
                                <span class="font-semibold text-ink ml-1">{{ $detailVal }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-4">
                    @if ($inq->proposal_pdf_path)
                        <a href="{{ asset('storage/'.$inq->proposal_pdf_path) }}" target="_blank" rel="noopener"
                           class="inline-flex items-center text-xs font-semibold text-burgundy hover:underline">
                            Unduh Lampiran Proposal PDF
                        </a>
                    @endif
                    @if ($inq->businessParam('company_profile_url'))
                        <a href="{{ $inq->businessParam('company_profile_url') }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center text-xs font-semibold text-burgundy hover:underline">
                            Buka Website / Company Profile
                        </a>
                    @endif
                </div>

                @if ($inq->status === 'approved_awaiting_confirmation')
                    <div class="rounded-xl bg-[#FFFBEB] border border-[#FDE68A] p-3.5 text-xs text-[#92400E] space-y-1">
                        <p class="font-semibold">
                            Email persetujuan telah diproses ke {{ $inq->contact_email ?? '-' }}.
                            Batas konfirmasi mitra (2x24 jam): <span class="font-mono">{{ $inq->confirmation_expires_at?->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i') }} WIB</span>.
                        </p>
                        @if (! empty($params['locked_booking_code']))
                            <p>Ruang meeting / area tenant sementara disiapkan: <span class="font-mono font-semibold">{{ $params['locked_booking_code'] }}</span></p>
                        @endif
                    </div>
                @elseif (in_array($inq->status, ['confirmed', 'approved'], true))
                    <div class="rounded-xl bg-[#ECFDF5] border border-[#A7F3D0] p-3 text-xs font-semibold text-[#065F46] space-y-1">
                        <p>
                            Kerja sama telah terkonfirmasi{{ $inq->partner_confirmed_at ? ' pada '.$inq->partner_confirmed_at->timezone(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('d M Y, H:i').' WIB' : '' }}.
                        </p>
                        @if (! empty($params['locked_booking_code']))
                            <p>Ruang Meeting / Area Tenant Terkunci: Kode Booking <span class="font-mono">{{ $params['locked_booking_code'] }}</span></p>
                        @endif
                    </div>
                @elseif ($inq->status === 'expired')
                    <div class="rounded-xl bg-sand/70 border border-[#241A15]/12 p-3 text-xs text-muted-mono">
                        Persetujuan kedaluwarsa karena mitra tidak mengonfirmasi email dalam batas waktu 2x24 jam.
                    </div>
                @elseif (in_array($inq->status, ['new', 'clarification_pending', 'pending_decision'], true))
                    <form method="POST" action="{{ route('owner.decisions.partnership', $inq) }}" class="bg-[#FAF7F1] rounded-xl p-4 border border-[#241A15]/12 space-y-3" x-data="{ lockRoom: false }">
                        @csrf
                        <input type="hidden" name="decision" value="approve">

                        <label class="inline-flex items-center gap-2 text-xs font-semibold text-ink">
                            <input type="checkbox" name="lock_room" value="1" x-model="lockRoom" class="w-4 h-4 rounded accent-[#6B1D23]">
                            <span>Opsional: Siapkan jadwal ruang meeting / area tenant pada {{ $inq->requested_date?->translatedFormat('d M Y') ?? 'besok' }}</span>
                        </label>

                        <div x-show="lockRoom" x-cloak class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div>
                                <label for="table-id-{{ $inq->id }}" class="block text-[11px] font-semibold text-muted-mono mb-1">Ruang Meeting / Area</label>
                                <select id="table-id-{{ $inq->id }}" name="table_id" class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-2.5 text-xs">
                                    @foreach ($tables as $tbl)
                                        <option value="{{ $tbl->id }}" @selected($tbl->code === 'MC-02')>
                                            {{ $tbl->code }} : {{ $tbl->name }} ({{ $tbl->capacity }} org)
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="start-hour-{{ $inq->id }}" class="block text-[11px] font-semibold text-muted-mono mb-1">Jam Mulai</label>
                                <input id="start-hour-{{ $inq->id }}" type="time" name="start_hour" value="14:00" class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-2.5 text-xs">
                            </div>
                            <div>
                                <label for="end-hour-{{ $inq->id }}" class="block text-[11px] font-semibold text-muted-mono mb-1">Jam Selesai</label>
                                <input id="end-hour-{{ $inq->id }}" type="time" name="end_hour" value="16:00" class="w-full min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-2.5 text-xs">
                            </div>
                        </div>

                        <div class="flex flex-wrap justify-end gap-2" x-data="{ approving: false }">
                            <button type="button" @click="showReject = !showReject"
                                    class="min-h-11 px-4 rounded-xl border border-[#FECDD3] bg-[#FFF1F2] text-[#9F1239] text-xs font-semibold">
                                Tolak Kerja Sama
                            </button>
                            <button type="button"
                                    :disabled="approving"
                                    @click="$dispatch('brise-confirm', {
                                        title: 'Setujui & Kirim Email Konfirmasi?',
                                        message: 'Email persetujuan dengan batas konfirmasi 2x24 jam akan langsung dikirim ke mitra ' + @js($inq->organization_name) + '.',
                                        confirmText: 'Ya, Setujui & Kirim Email',
                                        variant: 'success',
                                        onConfirm: () => { approving = true; $el.closest('form').submit(); }
                                    })"
                                    class="min-h-11 px-5 rounded-xl bg-[#065F46] hover:bg-[#044E3A] disabled:opacity-60 text-white text-xs font-semibold transition-colors">
                                <span x-text="approving ? 'Mengirim Email...' : 'Setujui & Kirim Email Konfirmasi (2x24 Jam)'"></span>
                            </button>
                        </div>
                    </form>

                    <div x-show="showReject" x-cloak class="rounded-xl bg-[#FFF1F2] border border-[#FECDD3] p-4">
                        <form method="POST" action="{{ route('owner.decisions.partnership', $inq) }}" class="space-y-2.5">
                            @csrf
                            <input type="hidden" name="decision" value="reject">
                            <label for="reject-reason-{{ $inq->id }}" class="block text-xs font-semibold text-[#9F1239]">Alasan Penolakan (Disimpan ke Memori Agentic AI)</label>
                            <textarea id="reject-reason-{{ $inq->id }}" name="rejection_reason" rows="2" required minlength="5"
                                      placeholder="Sebutkan alasan operasional penolakan..."
                                      class="w-full rounded-xl border border-[#FECDD3] bg-white px-3 py-2 text-xs"></textarea>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="showReject = false" class="min-h-11 px-3.5 rounded-lg text-xs text-muted-mono">Batal</button>
                                <button type="submit" class="min-h-11 px-4 rounded-lg bg-[#9F1239] text-white text-xs font-semibold">Konfirmasi Penolakan</button>
                            </div>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <div class="bg-[#FAF7F1] border border-[#241A15]/10 rounded-2xl p-8 text-center space-y-2">
                <p class="text-sm font-semibold text-ink">Belum ada pengajuan kerja sama pada filter ini.</p>
                <p class="text-xs text-muted-mono">Pengajuan baru dari halaman /kerjasama akan dievaluasi otomatis oleh AI.</p>
            </div>
        @endforelse
    </section>

    {{-- Right Column (5/12): Guardrail Business Rules --}}
    <section class="lg:col-span-5 bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs space-y-4">
        <div>
            <p class="font-mono text-[10px] uppercase tracking-[0.14em] text-burgundy font-semibold">Otoritas Pemilik</p>
            <h2 class="font-serif text-xl font-semibold text-ink">Kebijakan Guardrail Agentic AI</h2>
            <p class="text-xs text-muted-mono mt-0.5">
                Setiap transaksi PO, promo bundling, dan otomasi mitra divalidasi ketat terhadap batas numerik di bawah ini.
            </p>
        </div>

        <div class="space-y-4">
            @foreach ($rules as $rule)
                @php $val = is_array($rule->value) ? collect($rule->value)->first() : $rule->value; @endphp
                <form method="POST" action="{{ route('owner.decisions.rules.update', $rule) }}"
                      class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/12 p-4 space-y-2.5">
                    @csrf
                    @method('PUT')
                    <div>
                        <p class="font-mono text-[10px] text-burgundy">{{ $rule->key }}</p>
                        <label for="rule_{{ $rule->id }}" class="block text-sm font-semibold text-ink">{{ $rule->label }}</label>
                        @if ($rule->description)
                            <p class="text-xs text-muted-mono mt-0.5">{{ $rule->description }}</p>
                        @endif
                    </div>

                    <div class="flex items-center gap-2">
                        <input id="rule_{{ $rule->id }}"
                               type="number"
                               name="rule_value"
                               step="{{ $rule->value_type === 'decimal' ? '0.1' : '1' }}"
                               min="0"
                               value="{{ $val }}"
                               required
                               class="flex-1 min-h-11 rounded-xl border border-[#241A15]/18 bg-white px-3 py-2 text-sm font-mono font-semibold text-ink">
                        <button type="submit"
                                class="min-h-11 px-4 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold shrink-0">
                            Simpan
                        </button>
                    </div>
                </form>
            @endforeach
        </div>
    </section>
</div>
@endsection
