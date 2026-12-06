<x-app-layout :title="$medicament->nom_molecule" :header="'Référence — '.$medicament->libelle()">
    <x-page-header :title="$medicament->libelle()" :subtitle="($medicament->categorie ? ucfirst($medicament->categorie).' · ' : '').'Stock central : '.$medicament->qte_stock_centrale.' · utilisable (non périmé) : '.$medicament->quantiteUtilisable()">
        @if($medicament->enRupture())<x-badge color="red" size="md" dot>Rupture</x-badge>@elseif($medicament->estSousSeuil())<x-badge color="amber" size="md" dot>Sous seuil</x-badge>@else<x-badge color="emerald" size="md" dot>Disponible</x-badge>@endif
        <a href="{{ route('pharmacie.stocks.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Retour aux stocks</a>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Lots (ordre FEFO)" subtitle="Premier périmé, premier sorti" :padding="false" accent="accent">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Lot</th><th class="px-5 py-3">Expiration</th><th class="px-5 py-3 text-right">Restant / initial</th><th class="px-5 py-3">Fournisseur</th><th class="px-5 py-3">Actions</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($medicament->lots as $lot)
                                <tr class="{{ $lot->quantite <= 0 ? 'opacity-50' : '' }}">
                                    <td class="px-5 py-3 font-mono font-semibold">{{ $lot->numero_lot }}</td>
                                    <td class="px-5 py-3">{{ $lot->date_expiration->format('d/m/Y') }} @if($lot->estPerime())<x-badge color="red" size="xs">Périmé</x-badge>@elseif($lot->perimeBientot())<x-badge color="amber" size="xs">J-{{ $lot->joursAvantPeremption() }}</x-badge>@endif</td>
                                    <td class="px-5 py-3 text-right tabular-nums"><span class="font-bold">{{ $lot->quantite }}</span> <span class="text-slate-400">/ {{ $lot->quantite_initiale }}</span></td>
                                    <td class="px-5 py-3 text-slate-600">{{ $lot->fournisseur ?? '—' }}@if($lot->prix_achat) · {{ number_format($lot->prix_achat, 0, ',', ' ') }}@endif</td>
                                    <td class="px-5 py-3">
                                        <div class="flex flex-wrap gap-2">
                                            @if($lot->estPerime() && $lot->quantite > 0)
                                                <form method="POST" action="{{ route('pharmacie.lots.perime', $lot) }}" onsubmit="return confirm('Retirer ce lot périmé du stock ?')">@csrf<button class="rounded bg-red-600 px-2 py-1 text-xs font-bold text-white">Retirer (périmé)</button></form>
                                            @endif
                                            <form method="POST" action="{{ route('pharmacie.lots.ajuster', $lot) }}" class="flex gap-1">@csrf
                                                <input type="number" name="quantite" min="0" value="{{ $lot->quantite }}" class="w-20 rounded border-slate-300 text-xs">
                                                <input name="motif" placeholder="Motif inventaire" required class="w-32 rounded border-slate-300 text-xs">
                                                <button class="rounded bg-slate-700 px-2 py-1 text-xs font-bold text-white">Ajuster</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-6 text-center text-slate-500">Aucun lot. Réceptionnez un premier lot ci-contre.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>

            <x-card title="Mouvements de cette référence" :padding="false">
                <ul class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                    @forelse($medicament->mouvements as $m)
                        <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                            <span class="text-xs text-slate-400">{{ $m->created_at->format('d/m/Y H:i') }}</span>
                            <x-badge :color="$m->typeColor()" size="xs">{{ $m->typeLabel() }}</x-badge>
                            <span class="flex-1 truncate text-slate-600">{{ $m->motif }}</span>
                            <span class="text-xs text-slate-400">{{ $m->user?->name }}</span>
                            <span class="font-mono font-bold tabular-nums {{ $m->quantite > 0 && $m->type_mouvement !== 'sortie' && $m->type_mouvement !== 'perime' ? 'text-emerald-600' : 'text-red-600' }}">{{ $m->type_mouvement === 'ajustement' ? ($m->quantite > 0 ? '+' : '') : $m->sign() }}{{ $m->type_mouvement === 'ajustement' ? $m->quantite : abs($m->quantite) }}</span>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">Aucun mouvement.</li>
                    @endforelse
                </ul>
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Réceptionner un lot" accent="emerald">
                <form method="POST" action="{{ route('pharmacie.lots.store', $medicament) }}" class="space-y-3">
                    @csrf
                    <div><x-input-label value="Numéro de lot *" /><x-text-input name="numero_lot" class="mt-1 w-full font-mono" required /></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><x-input-label value="Quantité *" /><x-text-input name="quantite" type="number" min="1" class="mt-1 w-full" required /></div>
                        <div><x-input-label value="Expiration *" /><x-text-input name="date_expiration" type="date" min="{{ today()->addDay()->format('Y-m-d') }}" class="mt-1 w-full" required /></div>
                        <div><x-input-label value="Prix d'achat" /><x-text-input name="prix_achat" type="number" step="0.01" min="0" class="mt-1 w-full" /></div>
                        <div><x-input-label value="Fournisseur" /><x-text-input name="fournisseur" class="mt-1 w-full" /></div>
                    </div>
                    <button class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Enregistrer l'entrée</button>
                </form>
            </x-card>

            <x-card title="Déstockage manuel (FEFO)" accent="red">
                <form method="POST" action="{{ route('pharmacie.stocks.destocker', $medicament) }}" class="space-y-3">
                    @csrf
                    <div><x-input-label value="Quantité *" /><x-text-input name="quantite" type="number" min="1" max="{{ $medicament->quantiteUtilisable() }}" class="mt-1 w-full" required /></div>
                    <div><x-input-label value="Motif *" /><x-text-input name="motif" class="mt-1 w-full" placeholder="Usage interne bloc, casse, don…" required /></div>
                    <button class="w-full rounded-xl bg-red-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-red-700" @disabled($medicament->quantiteUtilisable() <= 0)>Déstocker</button>
                </form>
            </x-card>

            <x-card title="Remboursement par les assurances" accent="violet">
                <form method="POST" action="{{ route('pharmacie.stocks.remboursement', $medicament) }}" class="space-y-3" x-data="{ remboursable: {{ $medicament->remboursable ? 'true' : 'false' }} }">
                    @csrf @method('PATCH')
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="remboursable" value="1" @checked($medicament->remboursable) x-model="remboursable" class="mt-0.5 rounded border-slate-300 text-emerald-600">
                        <span>Remboursable par les assurances<span class="block text-[11px] text-slate-500">Décochez pour un produit qu'aucune assurance ne prend en charge.</span></span></label>
                    @if($mutuelles->isNotEmpty())
                        <div class="space-y-1.5 rounded-xl bg-slate-50 p-3" :class="remboursable ? '' : 'opacity-50'">
                            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Remboursé par</p>
                            @foreach($mutuelles as $mu)
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="rembourse[{{ $mu->id }}]" value="1" @checked(! $medicament->mutuellesExcluantes->contains($mu)) :disabled="! remboursable" class="rounded border-slate-300 text-violet-600">
                                    {{ $mu->nom }} <span class="text-[11px] {{ $mu->taux_medicament > 0 ? 'text-violet-700' : 'text-slate-400' }}">({{ $mu->taux_medicament > 0 ? 'médicaments à '.$mu->taux_medicament.' %' : 'ne couvre pas les médicaments' }})</span></label>
                            @endforeach
                        </div>
                    @endif
                    <button class="w-full rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-violet-700">Enregistrer</button>
                    <a href="{{ route('pharmacie.remboursements') }}" class="block text-center text-xs font-semibold text-brand-600 hover:underline">Tous les médicaments × mutuelles</a>
                </form>
            </x-card>

            <x-card title="Fiche référence">
                <form method="POST" action="{{ route('pharmacie.stocks.update', $medicament) }}" class="space-y-3">
                    @csrf @method('PATCH')
                    <div><x-input-label value="Molécule *" /><x-text-input name="nom_molecule" :value="$medicament->nom_molecule" class="mt-1 w-full" required /></div>
                    <div><x-input-label value="Forme / dosage" /><x-text-input name="forme_dosage" :value="$medicament->forme_dosage" class="mt-1 w-full" /></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><x-input-label value="Catégorie" /><x-text-input name="categorie" :value="$medicament->categorie" class="mt-1 w-full" /></div>
                        <div><x-input-label value="Code-barre" /><x-text-input name="code_barre" :value="$medicament->code_barre" class="mt-1 w-full" /></div>
                        <div><x-input-label value="Seuil d'alerte *" /><x-text-input name="seuil_alerte_rupture" type="number" min="0" :value="$medicament->seuil_alerte_rupture" class="mt-1 w-full" required /></div>
                        <div><x-input-label value="Prix unitaire *" /><x-text-input name="prix_unitaire" type="number" step="0.01" min="0" :value="$medicament->prix_unitaire" class="mt-1 w-full" required /></div>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="visibilite_medecin" value="1" @checked($medicament->visibilite_medecin) class="rounded border-slate-300 text-brand-600"> Visible par les médecins</label>
                    <button class="w-full rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-800">Mettre à jour</button>
                </form>
            </x-card>
        </div>
    </div>
</x-app-layout>
