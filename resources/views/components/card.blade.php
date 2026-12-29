@props([
    'padding' => 'p-5 sm:p-6',
])

<section {{ $attributes->merge(['class' => "bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs {$padding}"]) }}>
    {{ $slot }}
</section>
