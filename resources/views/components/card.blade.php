@props(['title' => null, 'subtitle' => null, 'padding' => true, 'accent' => null])
@php
    $accents = ['brand' => 'border-t-4 border-t-brand-600', 'accent' => 'border-t-4 border-t-accent-600', 'emerald' => 'border-t-4 border-t-emerald-500',
        'amber' => 'border-t-4 border-t-amber-500', 'red' => 'border-t-4 border-t-rose-500', 'violet' => 'border-t-4 border-t-violet-500'];
@endphp
<section {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200 bg-white shadow-card '.($accent ? ($accents[$accent] ?? '') : '')]) }}>
    @if($title || isset($actions))
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div>
                @if($title)<h3 class="text-base font-bold text-slate-900">{{ $title }}</h3>@endif
                @if($subtitle)<p class="text-xs text-slate-500 mt-0.5">{{ $subtitle }}</p>@endif
            </div>
            @isset($actions)<div class="flex items-center gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    <div class="{{ $padding ? 'p-5' : '' }}">{{ $slot }}</div>
</section>
