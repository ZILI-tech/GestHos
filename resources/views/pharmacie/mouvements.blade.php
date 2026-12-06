<x-app-layout title="Mouvements de stock" header="Mouvements de stock">
    <x-page-header title="Historique des mouvements" subtitle="Entrées, sorties FEFO (ordonnances et ventes au comptoir), retours, retraits de périmés et ajustements, avec lot et opérateur." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <select name="type" class="rounded-lg border-slate-300 text-sm"><option value="">Tous les types</option>@foreach(\App\Models\MouvementStock::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v['label'] }}</option>@endforeach</select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Médicament</th><th class="px-5 py-3">Lot</th><th class="px-5 py-3 text-right">Qté</th><th class="px-5 py-3">Motif</th><th class="px-5 py-3">Opérateur</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($mouvements as $m)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 text-xs text-slate-500 whitespace-nowrap">{{ $m->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="px-5 py-3"><x-badge :color="$m->typeColor()" size="xs">{{ $m->typeLabel() }}</x-badge></td>
                            <td class="px-5 py-3 font-medium">{{ $m->medicament->libelle() }}</td>
                            <td class="px-5 py-3 font-mono text-xs">{{ $m->lot?->numero_lot ?? '—' }}</td>
                            <td class="px-5 py-3 text-right font-mono font-bold tabular-nums {{ in_array($m->type_mouvement, ['sortie', 'perime']) || $m->quantite < 0 ? 'text-red-600' : 'text-emerald-600' }}">{{ $m->type_mouvement === 'ajustement' ? ($m->quantite > 0 ? '+'.$m->quantite : $m->quantite) : $m->sign().abs($m->quantite) }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $m->motif }}@if($m->ordonnance) <a href="{{ route('pharmacie.ordonnances.show', $m->ordonnance) }}" class="text-brand-600 hover:underline">ordonnance #{{ $m->ordonnance_id }}</a>@endif @if($m->venteComptoir) <a href="{{ route('pharmacie.ventes.show', $m->venteComptoir) }}" class="text-brand-600 hover:underline">vente {{ $m->venteComptoir->numero }}</a>@endif</td>
                            <td class="px-5 py-3 text-slate-500">{{ $m->user?->name ?? 'Système' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">Aucun mouvement.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($mouvements->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $mouvements->links() }}</div>@endif
    </x-card>
</x-app-layout>
