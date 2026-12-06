<x-app-layout title="Sessions de caisse" header="Sessions de caisse — comptabilité">
    <x-page-header title="Sessions de caisse" subtitle="Rapprochement des sessions : encaissements déclarés, espèces comptées, écarts." />
    @include('partials.alertes-caisse')
    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Caissier</th><th class="px-5 py-3">Ouverture</th><th class="px-5 py-3">Fermeture</th><th class="px-5 py-3 text-right">Paiements</th><th class="px-5 py-3 text-right">Fond</th><th class="px-5 py-3 text-right">Encaissé</th><th class="px-5 py-3 text-right">Compté</th><th class="px-5 py-3 text-right">Écart</th><th class="px-5 py-3">Statut</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($sessions as $s)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-medium">{{ $s->caissier->name }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $s->ouverte_at->format('d/m/Y H:i') }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $s->fermee_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ $s->paiements_count }}</td>
                            <td class="px-5 py-3 text-right tabular-nums text-slate-500">{{ number_format($s->fond_initial, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3 text-right font-bold tabular-nums">{{ number_format($s->total_encaisse, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ $s->montant_compte !== null ? number_format($s->montant_compte, 0, ',', ' ') : '—' }}</td>
                            <td class="px-5 py-3 text-right tabular-nums {{ $s->ecart === null ? '' : ((float) $s->ecart == 0 ? 'text-emerald-600' : 'font-bold text-red-600') }}">{{ $s->ecart === null ? '—' : number_format($s->ecart, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3"><x-badge :color="$s->estOuverte() ? 'emerald' : 'slate'" size="xs" dot>{{ $s->estOuverte() ? 'Ouverte' : 'Fermée' }}</x-badge>
                                @if($s->sousFondInitial())<span class="mt-1 block"><x-badge color="red" size="xs">Sous le fond initial</x-badge></span>@if($s->alerte_vue_at)<span class="block text-[11px] text-slate-400">traitée le {{ $s->alerte_vue_at->format('d/m H:i') }}{{ $s->alerteVuePar ? ' par '.$s->alerteVuePar->name : '' }}</span>@endif @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-5 py-8 text-center text-slate-500">Aucune session.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($sessions->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $sessions->links() }}</div>@endif
    </x-card>
</x-app-layout>
