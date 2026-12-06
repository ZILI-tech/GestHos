@props(['target'])
{{-- Bouton de dictée vocale rattaché à un champ texte (Web Speech API, fr-FR) --}}
<div x-data="dictee('{{ $target }}')" class="inline-flex items-center gap-2">
    <button type="button" @click="toggle()" x-show="supporte"
            class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition"
            :class="actif ? 'border-rose-300 bg-rose-50 text-rose-700' : 'border-slate-200 bg-white text-slate-600 hover:border-brand-300 hover:text-brand-700'">
        <svg class="h-4 w-4" :class="actif && 'animate-pulse'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z"/></svg>
        <span x-text="actif ? 'Arrêter la dictée' : 'Dicter'"></span>
    </button>
    <span x-show="!supporte" class="text-[11px] text-slate-400">Dictée vocale : utilisez Chrome ou Edge</span>
    <span x-show="interim" x-text="interim" class="text-xs italic text-slate-400 max-w-xs truncate"></span>
</div>
