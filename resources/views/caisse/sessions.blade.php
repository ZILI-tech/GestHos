<x-app-layout title="Sessions de caisse" header="Sessions de caisse">
    <x-page-header title="Sessions de caisse" subtitle="Ouvertures, fermetures et réconciliations journalières par agent." />
    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Caissier</th><th class="px-5 py-3">Ouverture</th><th class="px-5 py-3">Fermeture</th><th class="px-5 py-3 text-right">Paiements</th><th class="px-5 py-3 text-right">Encaissé</th><th class="px-5 py-3 text-right">Écart espèces</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($sessions as $s)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-medium">{{ $s->caissier->name }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $s->ouverte_at->format('d/m/Y H:i') }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $s->fermee_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ $s->paiements_count }}</td>
                            <td class="px-5 py-3 text-right font-bold tabular-nums">{{ number_format($s->total_encaisse, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3 text-right tabular-nums {{ $s->ecart === null ? '' : ((float) $s->ecart == 0 ? 'text-emerald-600' : 'font-bold text-red-600') }}">{{ $s->ecart === null ? '—' : number_format($s->ecart, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3"><x-badge :color="$s->estOuverte() ? 'emerald' : 'slate'" size="xs" dot>{{ $s->estOuverte() ? 'Ouverte' : 'Fermée' }}</x-badge></td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('caisse.sessions.show', $s) }}" class="font-semibold text-brand-600 hover:underline">Détail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Aucune session.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($sessions->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $sessions->links() }}</div>@endif
    </x-card>
</x-app-layout>
