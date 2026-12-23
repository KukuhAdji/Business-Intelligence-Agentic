@extends('layouts.app')

@section('title', 'Pencatatan Penjualan Harian')
@section('header', 'Pencatatan Penjualan Harian')

@section('content')
<div class="space-y-6">
    {{-- Summary & Quick Entry Form --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-2">
            <p class="font-mono text-[11px] font-medium uppercase tracking-wider text-muted-mono">Omzet Hari Ini</p>
            <p class="text-2xl font-bold text-ink font-mono tabular-nums">Rp {{ number_format($todayTotal, 0, ',', '.') }}</p>
            <p class="text-xs text-muted-mono"><span class="tabular-nums">{{ $todayCount }}</span> transaksi tercatat hari ini.</p>
        </div>

        <div class="lg:col-span-2 bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs">
            <h2 class="font-serif text-lg font-semibold text-ink mb-3">Catat Transaksi Penjualan Baru</h2>
            <form method="POST" action="{{ route('master.sales.store') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                @csrf
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-stone-600 mb-1">Menu</label>
                    <select name="menu_item_id" required class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm bg-white">
                        @foreach($menuItems as $item)
                            <option value="{{ $item->id }}">{{ $item->name }} — Rp {{ number_format($item->price_idr, 0, ',', '.') }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-stone-600 mb-1">Jumlah</label>
                    <input type="number" name="quantity" min="1" value="1" required class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-stone-600 mb-1">Pembayaran</label>
                    <select name="payment_method" required class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm bg-white">
                        <option value="qris">QRIS</option>
                        <option value="cash">Tunai</option>
                        <option value="debit">Debit</option>
                    </select>
                </div>
                <div class="sm:col-span-3">
                    <label class="block text-xs font-semibold text-stone-600 mb-1">Diskon (IDR, opsional)</label>
                    <input type="number" name="discount_idr" min="0" value="0" class="w-full rounded-xl border border-stone-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <button type="submit" class="w-full px-4 py-2 rounded-xl bg-burgundy text-[#F6F1E7] text-sm font-semibold hover:bg-burgundy-dark cursor-pointer transition">
                        Simpan Transaksi
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Sales Table --}}
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-[#241A15]/10 text-sm">
                <thead class="bg-parchment/80 font-mono text-[11px] font-semibold uppercase tracking-wider text-muted-mono">
                    <tr>
                        <th class="px-5 py-3 text-left">Kode &amp; Waktu</th>
                        <th class="px-5 py-3 text-left">Menu</th>
                        <th class="px-5 py-3 text-right">Qty</th>
                        <th class="px-5 py-3 text-right">Total (IDR)</th>
                        <th class="px-5 py-3 text-left">Metode</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#241A15]/8 bg-ivory">
                    @forelse($transactions as $tx)
                        <tr class="hover:bg-parchment/50 transition-colors">
                            <td class="px-5 py-3">
                                <p class="font-mono text-xs font-semibold text-ink">{{ $tx->transaction_code }}</p>
                                <p class="text-xs text-muted-mono tabular-nums">{{ $tx->sold_at?->format('d M Y H:i') }}</p>
                            </td>
                            <td class="px-5 py-3 font-medium text-ink">{{ $tx->menuItem?->name }}</td>
                            <td class="px-5 py-3 text-right font-mono tabular-nums text-ink">{{ $tx->quantity }}</td>
                            <td class="px-5 py-3 text-right font-mono font-bold tabular-nums text-ink">Rp {{ number_format($tx->total_idr, 0, ',', '.') }}</td>
                            <td class="px-5 py-3 uppercase text-xs font-semibold text-muted-mono">{{ $tx->payment_method }}</td>
                            <td class="px-5 py-3 text-right">
                                <form method="POST" action="{{ route('master.sales.destroy', $tx) }}" onsubmit="return confirm('Hapus catatan transaksi ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-semibold text-rose-700 hover:underline cursor-pointer">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-6 text-center text-stone-500">Belum ada transaksi penjualan tercatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
            <div class="p-4 border-t border-stone-200">
                {{ $transactions->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
