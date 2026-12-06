@props(['label', 'value', 'hint' => null, 'color' => 'brand', 'href' => null, 'icon' => null])
@php
    $accents = [
        'brand' => 'from-brand-600 to-accent-600', 'emerald' => 'from-emerald-500 to-teal-500', 'amber' => 'from-amber-500 to-orange-500',
        'red' => 'from-rose-500 to-red-600', 'violet' => 'from-violet-500 to-indigo-600', 'slate' => 'from-slate-500 to-slate-700',
        'cyan' => 'from-cyan-500 to-sky-600', 'orange' => 'from-orange-500 to-amber-600',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-card '.($href ? 'hover:border-brand-300 hover:shadow-md transition' : '')]) }}>
    <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r {{ $accents[$color] ?? $accents['brand'] }}"></span>
    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</p>
    <p class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums">{{ $value }}</p>
    @if($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
</{{ $tag }}>
