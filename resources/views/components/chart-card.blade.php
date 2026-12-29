@props([
    'title',
    'subtitle' => null,
    'canvasId',
    'ariaLabel' => null,
    'heightClass' => 'h-64 sm:h-72',
    'empty' => false,
    'emptyTitle' => 'Belum ada data untuk ditampilkan.',
    'emptyDescription' => null,
    'summary' => null,
])

<section {{ $attributes->merge(['class' => 'bg-ivory rounded-2xl border border-[#241A15]/10 p-5 sm:p-6 shadow-xs flex flex-col gap-4']) }}>
    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
        <div class="min-w-0">
            <h2 class="font-serif text-xl font-semibold text-ink leading-snug">{{ $title }}</h2>
            @if ($subtitle)
                <p class="text-xs text-muted-mono mt-0.5 leading-relaxed">{{ $subtitle }}</p>
            @endif
        </div>
        @if (isset($headerRight))
            <div class="shrink-0">
                {{ $headerRight }}
            </div>
        @endif
    </div>

    @if ($empty)
        <x-empty-state :title="$emptyTitle" :description="$emptyDescription" />
    @else
        <div class="relative {{ $heightClass }} w-full">
            <canvas id="{{ $canvasId }}" aria-label="{{ $ariaLabel ?: $title }}" role="img"></canvas>
        </div>
        @if ($summary)
            <p class="text-xs text-muted-mono border-t border-[#241A15]/8 pt-3 leading-relaxed">
                {{ $summary }}
            </p>
        @endif
    @endif

    @if ($slot->isNotEmpty())
        <div class="pt-1">
            {{ $slot }}
        </div>
    @endif
</section>
