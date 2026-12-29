@props([
    'title',
    'description' => null,
    'variant' => 'neutral',
])

@php
    $boxClass = match ($variant) {
        'success' => 'bg-[#ECFDF5] border-[#A7F3D0] text-[#065F46]',
        default   => 'bg-[#FAF7F1] border-[#241A15]/10 text-ink',
    };
    $descClass = $variant === 'success' ? 'text-[#065F46]/85' : 'text-muted-mono';
@endphp

<div {{ $attributes->merge(['class' => "rounded-xl border p-6 text-center space-y-2 {$boxClass}"]) }}>
    <p class="text-sm font-semibold">{{ $title }}</p>
    @if ($description)
        <p class="text-xs max-w-md mx-auto leading-relaxed {{ $descClass }}">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="pt-2 flex justify-center">
            {{ $slot }}
        </div>
    @endif
</div>
