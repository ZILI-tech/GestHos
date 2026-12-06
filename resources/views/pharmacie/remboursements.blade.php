<x-app-layout title="Remboursements" header="Remboursement des médicaments">
    @php $devise = config('gesthos.devise'); @endphp
    <x-page-header title="Remboursement par les assurances" subtitle="Cochez ce que chaque mutuelle rembourse. Un médicament décoché n'a aucune part d'assurance sur la facture : le patient le paie entièrement." />

    <div class="mb-6 rounded-2xl border border-violet-100 bg-violet-50/60 p-5 text-sm text-violet-950">
        <p>Les taux (par exemple « médicaments à 50 % ») sont fixés par le Directeur pour chaque mutuelle. Vous indiquez ici <b>quels médicaments</b> elle rembourse :</p>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-violet-900/90">
            <li><b>Remboursable</b> décoché : aucune assurance ne le prend en charge (produit de confort, cosmétique…).</li>
            <li>Case d'une mutuelle décochée : seule cette mutuelle ne le rembourse pas.</li>
            <li>Les changements valent pour les prochaines factures et les prochains ajouts ; ce qui est déjà facturé ne change pas.</li>
        </ul>
    </div>

    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input name="search" value="{{ request('search') }}" placeholder="Molécule, catégorie, code-barre" class="w-64 rounded-lg border-slate-300 text-sm">
            <select name="filtre" class="rounded-lg border-slate-300 text-sm">
                <option value="">Tous les médicaments</option>
                <option value="exclus" @selected(request('filtre') === 'exclus')>Non remboursés (par au moins une mutuelle)</option>
            </select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>

        @if($mutuelles->isEmpty())
            <div class="border-b border-slate-100 px-5 py-3 text-sm text-amber-800">Aucune mutuelle n'est encore enregistrée par le Directeur : vous pouvez seulement indiquer les médicaments jamais remboursés.</div>
        @endif

        <form method="POST" action="{{ route('pharmacie.remboursements.store') }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Médicament</th>
                            <th class="px-3 py-3 text-right">Prix</th>
                            <th class="px-3 py-3 text-center">Remboursable</th>
                            @foreach($mutuelles as $mu)
                                <th class="px-3 py-3 text-center normal-case">
                                    <span class="block text-xs font-bold text-slate-700">{{ $mu->nom }}</span>
                                    <span class="block text-[10px] font-semibold {{ $mu->taux_medicament > 0 ? 'text-violet-700' : 'text-slate-400' }}">{{ $mu->taux_medicament > 0 ? 'médicaments à '.$mu->taux_medicament.' %' : 'ne couvre pas les médicaments' }}</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($medicaments as $m)
                            @php $exclus = $m->mutuellesExcluantes->pluck('id'); @endphp
                            <tr x-data="{ remboursable: {{ $m->remboursable ? 'true' : 'false' }} }" class="hover:bg-slate-50" :class="remboursable ? '' : 'bg-rose-50/40'">
                                <td class="px-5 py-2.5">
                                    <input type="hidden" name="ids[]" value="{{ $m->id }}">
                                    <a href="{{ route('pharmacie.stocks.show', $m) }}" class="font-semibold text-slate-900 hover:text-brand-600">{{ $m->nom_molecule }}</a>
                                    <p class="text-xs text-slate-500">{{ $m->forme_dosage }}{{ $m->categorie ? ' · '.$m->categorie : '' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">{{ number_format($m->prix_unitaire, 0, ',', ' ') }}</td>
                                <td class="px-3 py-2.5 text-center"><input type="checkbox" name="remboursable[{{ $m->id }}]" value="1" @checked($m->remboursable) x-model="remboursable" class="h-4 w-4 rounded border-slate-300 text-emerald-600" aria-label="{{ $m->nom_molecule }} remboursable"></td>
                                @foreach($mutuelles as $mu)
                                    <td class="px-3 py-2.5 text-center">
                                        <input type="checkbox" name="rembourse[{{ $m->id }}][{{ $mu->id }}]" value="1" @checked(! $exclus->contains($mu->id)) :disabled="! remboursable"
                                               class="h-4 w-4 rounded border-slate-300 text-violet-600 disabled:opacity-30" aria-label="{{ $m->nom_molecule }} remboursé par {{ $mu->nom }}">
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ 3 + $mutuelles->count() }}" class="px-5 py-8 text-center text-slate-500">Aucun médicament.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($medicaments->isNotEmpty())
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
                    <p class="text-xs text-slate-500">Seuls les médicaments de cette page sont enregistrés. Chaque changement est inscrit au journal.</p>
                    <button class="rounded-xl bg-violet-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-violet-700">Enregistrer cette page</button>
                </div>
            @endif
        </form>
        @if($medicaments->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $medicaments->links() }}</div>@endif
    </x-card>
</x-app-layout>
