@props([
    'variant' => 'neutral',
])

@php
    $classes = match ($variant) {
        'success' => 'bg-[#ECFDF5] text-[#065F46] border-[#A7F3D0]',
        'warning' => 'bg-[#FFFBEB] text-[#92400E] border-[#FDE68A]',
        'danger'  => 'bg-[#FFF1F2] text-[#9F1239] border-[#FECDD3]',
        'brand'   => 'bg-burgundy text-[#FAF7F1] border-burgundy',
        'dark'    => 'bg-[#241A15] text-[#F6F1E7] border-[#241A15]',
        default   => 'bg-sand text-ink border-[#241A15]/12',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold border {$classes}"]) }}>
    {{ $slot }}
</span>
