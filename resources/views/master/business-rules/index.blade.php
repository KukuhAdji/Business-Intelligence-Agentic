@extends('layouts.app')

@section('title', 'Aturan Bisnis & Guardrail')
@section('header', 'Aturan Bisnis & Guardrail Otonomi')

@section('content')
<div class="space-y-6">
    <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="font-serif text-lg sm:text-xl font-semibold text-ink">Konfigurasi Guardrail Agen AI (<code class="font-mono text-xs bg-sand/70 px-1.5 py-0.5 rounded">business_rules</code>)</h2>
            <p class="text-xs text-muted-mono mt-0.5">
                Menentukan plafon PO, batas margin promo minimum, batas reservasi grup otomatis, dan lead time default.
            </p>
        </div>
        @if(! auth()->user()->isOwner())
            <span class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                Mode Baca-Saja (Hanya Owner yang dapat mengubah aturan bisnis)
            </span>
        @endif
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @foreach($rules as $rule)
            @php
                $valArray = is_array($rule->value) ? $rule->value : [];
                $firstVal = $valArray !== [] ? reset($valArray) : 0;
            @endphp
            <div class="bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs space-y-4">
                <div>
                    <span class="font-mono px-2 py-0.5 rounded-md text-[11px] font-bold bg-sand text-ink">{{ $rule->key }}</span>
                    <h3 class="mt-2 font-serif text-lg font-semibold text-ink">{{ $rule->label }}</h3>
                    <p class="mt-1 text-xs text-muted-mono">{{ $rule->description }}</p>
                </div>

                <form method="POST" action="{{ route('master.business-rules.update', $rule) }}" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-semibold text-muted-mono mb-1">
                            Nilai ({{ $rule->value_type === 'decimal' ? 'Desimal / %' : 'Angka Bulat' }})
                        </label>
                        <input type="number"
                               step="{{ $rule->value_type === 'decimal' ? '0.1' : '1' }}"
                               name="rule_value"
                               value="{{ $firstVal }}"
                               @disabled(! auth()->user()->isOwner())
                               class="w-full rounded-xl border border-[#241A15]/20 bg-white px-3 py-2 text-sm font-mono tabular-nums disabled:bg-parchment disabled:text-muted-mono">
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-muted-mono">
                        <span>Diperbarui oleh: {{ $rule->updater?->name ?? 'Sistem' }}</span>
                        @if(auth()->user()->isOwner())
                            <button type="submit"
                                    class="px-3.5 py-1.5 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#F6F1E7] text-xs font-semibold transition cursor-pointer">
                                Simpan Perubahan
                            </button>
                        @endif
                    </div>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endsection
