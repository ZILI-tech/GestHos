@php
    $types = [
        'success' => ['bg-emerald-50 border-emerald-200 text-emerald-800', 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        'warning' => ['bg-amber-50 border-amber-200 text-amber-800', 'M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z'],
        'error' => ['bg-rose-50 border-rose-200 text-rose-800', 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126z'],
        'info' => ['bg-sky-50 border-sky-200 text-sky-800', 'M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z'],
    ];
@endphp
<div class="space-y-3 mb-6 empty:hidden">
    @foreach(['success', 'warning', 'error', 'info'] as $type)
        @if(session($type))
            <div x-data="{ show: true }" x-show="show" class="flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-sm {{ $types[$type][0] }}">
                <svg class="mt-0.5 h-5 w-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $types[$type][1] }}"/></svg>
                <div class="flex-1 font-medium">{{ session($type) }}</div>
                <button @click="show = false" class="opacity-60 hover:opacity-100" aria-label="Fermer">&times;</button>
            </div>
        @endif
    @endforeach

    @if($errors->any())
        <div class="flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-sm {{ $types['error'][0] }}">
            <svg class="mt-0.5 h-5 w-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $types['error'][1] }}"/></svg>
            <ul class="flex-1 space-y-0.5 font-medium">
                @foreach($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
