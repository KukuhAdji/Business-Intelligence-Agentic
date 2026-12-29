@props([
    'label',
    'value',
    'unit' => null,
    'badge' => null,
    'badgeVariant' => 'neutral',
    'valueClass' => 'text-ink',
])

<div {{ $attributes->merge(['class' => 'bg-ivory rounded-2xl border border-[#241A15]/10 p-5 shadow-xs flex flex-col justify-between']) }}>
    <div class="flex items-start justify-between gap-2">
        <p class="text-xs font-semibold text-muted-mono leading-snug">{{ $label }}</p>
        @if ($badge)
            <x-badge :variant="$badgeVariant" class="shrink-0">{{ $badge }}</x-badge>
        @endif
    </div>
    <p class="mt-2.5 font-mono text-2xl sm:text-[26px] font-bold tabular-nums leading-tight {{ $valueClass }}">
        {{ $value }}@if($unit) <span class="text-sm font-sans font-normal text-muted-mono">{{ $unit }}</span>@endif
    </p>
    @if ($slot->isNotEmpty())
        <div class="mt-2 text-xs text-muted-mono leading-relaxed">
            {{ $slot }}
        </div>
    @endif
</div>
