<x-app-layout title="Stocks" header="Stocks & lots">
    <x-page-header title="Stocks de la pharmacie centrale" subtitle="Références, quantités, seuils d'alerte et lots FEFO.">
        <button x-data @click="$dispatch('open-modal', 'nouvelle-reference')" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700">+ Nouvelle référence</button>
    </x-page-header>

    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input name="search" value="{{ request('search') }}" placeholder="Molécule, code-barre, catégorie" class="w-64 rounded-lg border-slate-300 text-sm">
            <select name="filtre" class="rounded-lg border-slate-300 text-sm"><option value="">Tout</option><option value="rupture" @selected(request('filtre') === 'rupture')>Ruptures</option><option value="seuil" @selected(request('filtre') === 'seuil')>Sous seuil</option></select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Référence</th><th class="px-5 py-3">Catégorie</th><th class="px-5 py-3 text-right">Stock</th><th class="px-5 py-3 text-right">Seuil</th><th class="px-5 py-3">Prochain lot (FEFO)</th><th class="px-5 py-3 text-right">Prix</th><th class="px-5 py-3">État</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($medicaments as $m)
                        @php $lot = $m->lots->where('quantite', '>', 0)->sortBy('date_expiration')->first(); @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3"><a href="{{ route('pharmacie.stocks.show', $m) }}" class="font-semibold text-slate-900 hover:text-brand-600">{{ $m->nom_molecule }}</a><p class="text-xs text-slate-500">{{ $m->forme_dosage }}@if($m->code_barre) · {{ $m->code_barre }}@endif</p></td>
                            <td class="px-5 py-3 text-slate-600">{{ $m->categorie ?? '—' }}</td>
                            <td class="px-5 py-3 text-right font-bold tabular-nums">{{ $m->qte_stock_centrale }}</td>
                            <td class="px-5 py-3 text-right text-slate-500 tabular-nums">{{ $m->seuil_alerte_rupture }}</td>
                            <td class="px-5 py-3 text-xs">@if($lot){{ $lot->numero_lot }} · <span class="{{ $lot->estPerime() ? 'font-bold text-red-600' : ($lot->perimeBientot() ? 'text-amber-600' : 'text-slate-500') }}">exp. {{ $lot->date_expiration->format('d/m/Y') }}</span>@else —@endif</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ number_format($m->prix_unitaire, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3">@if($m->enRupture())<x-badge color="red" size="xs" dot>Rupture</x-badge>@elseif($m->estSousSeuil())<x-badge color="amber" size="xs" dot>Stock faible</x-badge>@else<x-badge color="emerald" size="xs" dot>Disponible</x-badge>@endif @if(! $m->visibilite_medecin)<x-badge color="slate" size="xs">Masqué méd.</x-badge>@endif @unless($m->remboursable)<x-badge color="rose" size="xs">Non remboursable</x-badge>@endunless</td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('pharmacie.stocks.show', $m) }}" class="font-semibold text-brand-600 hover:underline">Gérer</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Aucune référence.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($medicaments->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $medicaments->links() }}</div>@endif
    </x-card>

    <x-modal name="nouvelle-reference" focusable>
        <form method="POST" action="{{ route('pharmacie.stocks.store') }}" class="p-6 space-y-4">
            @csrf
            <h3 class="text-lg font-bold">Nouvelle référence</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2"><x-input-label value="Molécule / nom *" /><x-text-input name="nom_molecule" class="mt-1 w-full" required /></div>
                <div><x-input-label value="Forme / dosage" /><x-text-input name="forme_dosage" class="mt-1 w-full" placeholder="Comprimé 500 mg" /></div>
                <div><x-input-label value="Catégorie" /><x-text-input name="categorie" class="mt-1 w-full" placeholder="antalgique" /></div>
                <div><x-input-label value="Code-barre" /><x-text-input name="code_barre" class="mt-1 w-full" /></div>
                <div><x-input-label value="Seuil d'alerte *" /><x-text-input name="seuil_alerte_rupture" type="number" min="0" value="10" class="mt-1 w-full" required /></div>
                <div><x-input-label value="Prix de vente unitaire *" /><x-text-input name="prix_unitaire" type="number" step="0.01" min="0" class="mt-1 w-full" required /></div>
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="visibilite_medecin" value="1" checked class="rounded border-slate-300 text-brand-600"> Visible par les médecins pour prescription</label>
                <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="remboursable" value="0"><input type="checkbox" name="remboursable" value="1" checked class="rounded border-slate-300 text-violet-600"> Remboursable par les assurances</label>
            </div>
            <div class="flex justify-end gap-3"><button type="button" x-on:click="$dispatch('close')" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold">Annuler</button><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-bold text-white">Créer</button></div>
        </form>
    </x-modal>
</x-app-layout>
