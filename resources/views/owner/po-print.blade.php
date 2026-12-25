<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Purchase Order {{ $order->po_code }} : BRISE Coffee &amp; Eatery Jember</title>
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
    <div class="no-print flex flex-wrap items-center justify-between gap-3 bg-ivory rounded-2xl border border-[#241A15]/10 p-4 shadow-xs">
        <a href="{{ route('owner.stock-alerts.index', ['selected' => $order->stock_alert_id]) }}"
           class="min-h-11 inline-flex items-center text-sm font-semibold text-ink hover:text-burgundy hover:underline">
            Kembali ke Notifikasi Stok
        </a>
        <div class="flex flex-wrap items-center gap-2">
            @if ($order->pdf_storage_path)
                <a href="{{ asset('storage/'.$order->pdf_storage_path) }}" target="_blank" rel="noopener"
                   class="min-h-11 inline-flex items-center px-4 rounded-xl border border-[#241A15]/20 bg-[#FAF7F1] hover:bg-sand text-ink text-xs font-semibold">
                    Unduh PDF Asli
                </a>
            @endif
            <button type="button" onclick="window.print()"
                    class="min-h-11 px-5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] text-xs font-semibold">
                Cetak Dokumen PO
            </button>
        </div>
    </div>

    <div class="print-sheet bg-white rounded-2xl border border-[#241A15]/14 p-6 sm:p-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b border-[#241A15]/15 pb-5">
            <div>
                <p class="font-mono text-[11px] font-semibold uppercase tracking-[0.16em] text-burgundy">Purchase Order Resmi</p>
                <h1 class="font-sans text-2xl font-extrabold tracking-tight text-ink mt-1">
                    BRISE<span class="text-burgundy">.</span> <span class="font-serif font-semibold">Coffee &amp; Eatery Jember</span>
                </h1>
                <p class="text-xs text-muted-mono mt-1">Jl. Kalimantan, Jember, Jawa Timur &middot; operasional@brise-jember.id</p>
            </div>
            <div class="sm:text-right text-xs space-y-1">
                <p><span class="text-muted-mono">Kode PO:</span> <strong class="font-mono text-ink">{{ $order->po_code }}</strong></p>
                <p><span class="text-muted-mono">Status:</span> <strong class="uppercase text-[#065F46]">{{ str_replace('_', ' ', $order->status) }}</strong></p>
                <p><span class="text-muted-mono">Target Kirim:</span> <span class="font-mono">{{ $order->expected_delivery_date?->translatedFormat('d M Y') ?? '-' }}</span></p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs sm:text-sm">
            <div class="bg-[#FAF7F1] rounded-xl p-4 border border-[#241A15]/10">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-wider text-muted-mono mb-1">Mitra Pemasok Tujuan</p>
                <p class="font-bold text-ink">{{ $order->supplier?->name }}</p>
                <p class="text-xs text-muted-mono mt-0.5">PIC: {{ $order->supplier?->contact_name }} &middot; {{ $order->supplier?->whatsapp_number ?: $order->supplier?->phone }}</p>
                @if ($order->supplier?->email)
                    <p class="text-xs text-muted-mono">{{ $order->supplier->email }}</p>
                @endif
            </div>
            <div class="bg-[#FAF7F1] rounded-xl p-4 border border-[#241A15]/10">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-wider text-muted-mono mb-1">Otorisasi Pengadaan</p>
                <p class="font-bold text-ink">{{ $order->ownerApprover?->name ?? 'Otomatis dalam Guardrail BRISE-Agent BI' }}</p>
                <p class="text-xs text-muted-mono mt-0.5">Waktu: {{ $order->approved_at?->translatedFormat('d M Y H:i') ?? $order->updated_at?->translatedFormat('d M Y H:i') }}</p>
            </div>
        </div>

        <div class="rounded-xl border border-[#241A15]/14 overflow-hidden">
            <table class="w-full text-xs sm:text-sm">
                <thead class="bg-[#241A15] text-[#F6F1E7] font-mono text-[10px] uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3 text-left">SKU</th>
                        <th class="px-4 py-3 text-left">Nama Bahan Baku</th>
                        <th class="px-4 py-3 text-right">Kuantitas</th>
                        <th class="px-4 py-3 text-right">Harga Satuan</th>
                        <th class="px-4 py-3 text-right">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/10">
                    @foreach (($order->items ?? []) as $item)
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-muted-mono">{{ $item['ingredient_sku'] ?? '-' }}</td>
                            <td class="px-4 py-3 font-semibold text-ink">{{ $item['ingredient_name'] ?? '-' }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format((float) ($item['quantity'] ?? 0), 0, ',', '.') }} {{ $item['unit'] ?? '' }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format((int) ($item['unit_cost_idr'] ?? 0), 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold tabular-nums">Rp {{ number_format((int) ($item['subtotal_idr'] ?? 0), 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-[#FAF7F1] border-t border-[#241A15]/15">
                    <tr>
                        <td colspan="4" class="px-4 py-3 text-right font-bold text-ink">Total Nilai Purchase Order</td>
                        <td class="px-4 py-3 text-right font-mono font-bold text-base text-burgundy tabular-nums">
                            Rp {{ number_format($order->total_idr, 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($order->notes)
            <div class="rounded-xl bg-[#FAF7F1] border border-[#241A15]/12 p-3.5 text-xs text-ink">
                <strong>Catatan Pengiriman:</strong> {{ $order->notes }}
            </div>
        @endif
    </div>
</div>
</body>
</html>
