@props(['color' => 'slate', 'size' => 'sm', 'dot' => false])
@php
    $palette = [
        'slate' => 'bg-slate-100 text-slate-700 ring-slate-200',
        'gray' => 'bg-gray-100 text-gray-700 ring-gray-200',
        'sky' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'blue' => 'bg-blue-50 text-blue-700 ring-blue-200',
        'violet' => 'bg-violet-50 text-violet-700 ring-violet-200',
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'orange' => 'bg-orange-50 text-orange-700 ring-orange-200',
        'red' => 'bg-red-50 text-red-700 ring-red-200',
        'rose' => 'bg-rose-50 text-rose-700 ring-rose-200',
        'cyan' => 'bg-cyan-50 text-cyan-700 ring-cyan-200',
        'indigo' => 'bg-indigo-50 text-indigo-700 ring-indigo-200',
        'teal' => 'bg-teal-50 text-teal-700 ring-teal-200',
    ];
    $dots = [
        'slate' => 'bg-slate-400', 'gray' => 'bg-gray-400', 'sky' => 'bg-sky-500', 'blue' => 'bg-blue-500', 'violet' => 'bg-violet-500',
        'emerald' => 'bg-emerald-500', 'amber' => 'bg-amber-500', 'orange' => 'bg-orange-500', 'red' => 'bg-red-500',
        'rose' => 'bg-rose-500', 'cyan' => 'bg-cyan-500', 'indigo' => 'bg-indigo-500', 'teal' => 'bg-teal-500',
    ];
    $sizes = ['xs' => 'px-1.5 py-0.5 text-[10px]', 'sm' => 'px-2.5 py-0.5 text-xs', 'md' => 'px-3 py-1 text-sm'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full font-semibold ring-1 ring-inset whitespace-nowrap '.($palette[$color] ?? $palette['slate']).' '.($sizes[$size] ?? $sizes['sm'])]) }}>
    @if($dot)<span class="h-1.5 w-1.5 rounded-full {{ $dots[$color] ?? $dots['slate'] }}"></span>@endif
    {{ $slot }}
</span>
