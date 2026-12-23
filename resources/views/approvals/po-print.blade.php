<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Draf PO {{ $proposal->proposal_code }} — BRISE Coffee Shop Jember</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    <style>
        @media print {
            .no-print { display: none !important; }
            html, body {
                background: #ffffff !important;
                background-image: none !important;
                color: #241A15 !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .print-sheet {
                border: 1px solid #d6d3d1 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }
        }
    </style>
</head>
<body class="bg-parchment text-ink antialiased p-4 sm:p-8 print:bg-white print:p-0">
<div class="max-w-3xl mx-auto space-y-4">
    {{-- Action Bar --}}
    <div class="no-print flex flex-wrap items-center justify-between gap-3 bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
        <a href="{{ route('approvals.index', ['status' => 'all', 'selected' => $proposal->id]) }}"
           class="text-sm font-semibold text-ink hover:text-burgundy hover:underline">
            &larr; Kembali ke Pusat Persetujuan
        </a>
        <div class="flex items-center gap-2">
            <button type="button"
                    onclick="downloadPoSummary()"
                    class="px-3.5 py-2 rounded-xl border border-[#241A15]/20 bg-ivory hover:bg-sand/60 text-ink text-xs sm:text-sm font-semibold cursor-pointer transition">
                Unduh Ringkasan (.txt)
            </button>
            <button type="button"
                    onclick="window.print()"
                    class="px-4 py-2 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-xs sm:text-sm font-semibold cursor-pointer transition">
                Cetak / Simpan PDF
            </button>
        </div>
    </div>

    {{-- Printable PO Document --}}
    <div class="print-sheet bg-white rounded-2xl border border-[#241A15]/12 p-6 sm:p-8 shadow-sm space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 border-b border-[#241A15]/15 pb-5">
            <div>
                <p class="font-mono text-[11px] font-semibold uppercase tracking-[0.16em] text-burgundy">Purchase Order (PO)</p>
                <h1 class="font-sans text-2xl font-extrabold tracking-tight text-ink mt-1">
                    BRISE<span class="text-burgundy">.</span> <span class="font-serif font-semibold">Coffee Shop Jember</span>
                </h1>
                <p class="text-xs text-muted-mono mt-1">Dokumen Draf PO Internal (Tanpa Integrasi Pembayaran)</p>
            </div>
            <div class="sm:text-right text-xs space-y-1">
                <p><span class="text-muted-mono">Kode PO:</span> <strong class="font-mono text-ink tabular-nums">{{ $proposal->proposal_code }}</strong></p>
                <p><span class="text-muted-mono">Status:</span> <strong class="uppercase text-emerald-700">{{ $proposal->status }}</strong></p>
                <p><span class="text-muted-mono">Disetujui:</span> <span class="tabular-nums">{{ $proposal->decided_at?->translatedFormat('d M Y H:i') ?? now()->translatedFormat('d M Y H:i') }}</span></p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs sm:text-sm">
            <div class="bg-stone-50 rounded-xl p-4 border border-stone-200">
                <p class="text-xs font-bold uppercase text-stone-500 mb-1">Pemasok Tujuan</p>
                <p class="font-bold text-espresso-900">{{ $payload['supplier_name'] ?? 'Pemasok Terpilih' }}</p>
                @if(!empty($payload['expected_delivery_date']))
                    <p class="text-xs text-stone-600 mt-1">Target Kirim: {{ $payload['expected_delivery_date'] }}</p>
                @endif
            </div>
            <div class="bg-stone-50 rounded-xl p-4 border border-stone-200">
                <p class="text-xs font-bold uppercase text-stone-500 mb-1">Otorisasi Owner (Tingkat 3)</p>
                <p class="font-bold text-espresso-900">{{ $proposal->decider?->name ?? 'Owner BRISE' }}</p>
                <p class="text-xs text-stone-600 mt-1">{{ $proposal->title }}</p>
            </div>
        </div>

        <div class="rounded-xl border border-stone-200 overflow-hidden">
            <table class="w-full text-xs sm:text-sm">
                <thead class="bg-stone-50 border-b border-stone-200 text-stone-600">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">SKU</th>
                        <th class="px-4 py-3 text-left font-semibold">Nama Bahan</th>
                        <th class="px-4 py-3 text-right font-semibold">Kuantitas</th>
                        <th class="px-4 py-3 text-right font-semibold">Harga Satuan</th>
                        <th class="px-4 py-3 text-right font-semibold">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @foreach(($payload['items'] ?? []) as $item)
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-stone-600">{{ $item['ingredient_sku'] ?? '-' }}</td>
                            <td class="px-4 py-3 font-semibold text-espresso-900">{{ $item['ingredient_name'] ?? '-' }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format((int) ($item['quantity'] ?? 0), 0, ',', '.') }} {{ $item['unit'] ?? '' }}</td>
                            <td class="px-4 py-3 text-right">Rp {{ number_format((int) ($item['unit_cost_idr'] ?? 0), 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-semibold">Rp {{ number_format((int) ($item['subtotal_idr'] ?? 0), 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-stone-50 border-t border-stone-200">
                    <tr>
                        <td colspan="4" class="px-4 py-3 text-right font-bold text-stone-700">Total Nilai PO</td>
                        <td class="px-4 py-3 text-right font-bold text-base text-espresso-900">
                            Rp {{ number_format((int) ($payload['total_idr'] ?? 0), 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if(!empty($payload['edit_notes']))
            <div class="rounded-xl bg-amber-50 border border-amber-200 p-3.5 text-xs text-amber-900">
                <strong>Catatan Penyesuaian Owner:</strong> {{ $payload['edit_notes'] }}
            </div>
        @endif
    </div>
</div>

<script>
function downloadPoSummary() {
    const lines = [
        'BRISE COFFEE SHOP JEMBER - PURCHASE ORDER',
        'Kode PO   : {{ $proposal->proposal_code }}',
        'Pemasok   : {{ $payload['supplier_name'] ?? '-' }}',
        'Disetujui : {{ $proposal->decider?->name ?? 'Owner' }} ({{ $proposal->decided_at?->toDateTimeString() ?? now()->toDateTimeString() }})',
        '--------------------------------------------------',
        @foreach(($payload['items'] ?? []) as $item)
        '- {{ $item['ingredient_name'] ?? '-' }} ({{ $item['ingredient_sku'] ?? '-' }}): {{ (int) ($item['quantity'] ?? 0) }} {{ $item['unit'] ?? '' }} x Rp {{ number_format((int) ($item['unit_cost_idr'] ?? 0), 0, ',', '.') }} = Rp {{ number_format((int) ($item['subtotal_idr'] ?? 0), 0, ',', '.') }}',
        @endforeach
        '--------------------------------------------------',
        'TOTAL PO  : Rp {{ number_format((int) ($payload['total_idr'] ?? 0), 0, ',', '.') }}'
    ];
    const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = '{{ $proposal->proposal_code }}.txt';
    a.click();
    URL.revokeObjectURL(url);
}
</script>
</body>
</html>
