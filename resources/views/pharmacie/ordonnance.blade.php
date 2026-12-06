<x-app-layout :title="'Ordonnance #'.$ordonnance->id" :header="'Ordonnance #'.$ordonnance->id.' — '.$ordonnance->dossier->patient->name">
    @php
        $d = $ordonnance->dossier;
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        // Données pour le calcul en direct du montant de la délivrance (quantité saisie × prix unitaire)
        $prix = [];
        $quantites = [];
        foreach ($ordonnance->lignes as $l) {
            $prix[$l->id] = $l->prixUnitaire();
            if ($l->resteADelivrer() > 0 && $ordonnance->estEnAttente()) {
                $quantites[$l->id] = min($l->resteADelivrer(), $l->medicament->quantiteUtilisable());
            }
        }
    @endphp
    <x-page-header :title="'Ordonnance #'.$ordonnance->id" :subtitle="$d->patient->name.' · '.$d->code_acces.' · '.($d->bloc?->nom ?? '').' · prescrite par Dr '.($ordonnance->medecin?->name ?? '—').' le '.$ordonnance->created_at->format('d/m/Y à H:i')">
        <x-badge :color="$ordonnance->statutColor()" size="md" dot>{{ $ordonnance->statutLabel() }}</x-badge>
        <a href="{{ route('pharmacie.ordonnances.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Retour</a>
    </x-page-header>

    @if($ordonnance->modifiee_at)
        <div class="mb-4 rounded-2xl border-2 {{ $ordonnance->statut === 'annulee' ? 'border-rose-300 bg-rose-50 text-rose-900' : 'border-amber-300 bg-amber-50 text-amber-900' }} px-5 py-3 text-sm">
            <span class="font-bold">{{ $ordonnance->statut === 'annulee' ? 'Ordonnance annulée' : 'Ordonnance modifiée' }} par le médecin</span>
            le {{ $ordonnance->modifiee_at->format('d/m/Y à H:i') }}@if($ordonnance->modificateur) (Dr {{ $ordonnance->modificateur->name }})@endif.
            {{ $ordonnance->statut === 'annulee' ? 'Ne pas délivrer.' : 'Les quantités ci-dessous sont à jour ; ce qui a déjà été remis reste acquis.' }}
        </div>
    @endif

    @php $alertesLignes = $alertesLignes ?? []; $nonConfirmees = $nonConfirmees ?? []; @endphp
    @if($alertesLignes !== [])
        <div class="mb-4 rounded-2xl border-2 border-rose-300 bg-rose-50 px-5 py-3 text-sm text-rose-900">
            <p class="font-extrabold">⚠ Allergie du patient : {{ $d->patient->allergies }}</p>
            <ul class="mt-1 list-disc pl-5">@foreach(\App\Services\AllergieService::messages(array_merge([], ...array_values($alertesLignes))) as $m)<li>{{ $m }}</li>@endforeach</ul>
            @if($nonConfirmees === [])
                <p class="mt-2 text-xs font-semibold">Prescription maintenue en connaissance de cause par le Dr {{ $ordonnance->allergieConfirmeePar?->name ?? $ordonnance->medecin?->name }}@if($ordonnance->allergie_confirmee_at) le {{ $ordonnance->allergie_confirmee_at->format('d/m/Y à H:i') }}@endif.</p>
            @else
                <p class="mt-2 text-xs font-semibold">Le médecin n'a pas confirmé cette prescription malgré l'allergie : appelez le prescripteur avant de délivrer.</p>
            @endif
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <x-card title="Délivrance FEFO" subtitle="Prix unitaires et totaux affichés pour chaque médicament. Les quantités sont prélevées sur les lots qui périment le plus tôt (lots périmés exclus)." :padding="false" accent="accent">
                <form method="POST" action="{{ route('pharmacie.ordonnances.delivrer', $ordonnance) }}"
                      x-data="{
                          q: @js((object) $quantites), pu: @js((object) $prix),
                          get montant() { return Object.keys(this.q).reduce((s, k) => s + (parseInt(this.q[k]) || 0) * (this.pu[k] || 0), 0); },
                          ligne(id) { return (parseInt(this.q[id]) || 0) * (this.pu[id] || 0); },
                          fmt(n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(Math.round(n)); }
                      }">
                    @csrf
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-3">Médicament</th>
                                    <th class="px-3 py-3 text-right">Prescrit</th>
                                    <th class="px-3 py-3 text-right">P.U. ({{ $devise }})</th>
                                    <th class="px-3 py-3 text-right">Prix total</th>
                                    <th class="px-3 py-3 text-right">Délivré</th>
                                    <th class="px-3 py-3 text-right">Stock</th>
                                    <th class="px-3 py-3 text-right">Délivrer</th>
                                    <th class="px-4 py-3 text-right">Montant</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($ordonnance->lignes as $l)
                                    @php $reste = $l->resteADelivrer(); $dispo = $l->medicament->quantiteUtilisable(); $lot = $l->medicament->lotLePlusProche(); @endphp
                                    <tr class="align-top">
                                        <td class="px-4 py-3">
                                            <p class="font-semibold">{{ $l->medicament->libelle() }}
                                                @if($d->patient->assurance_nom && ! $l->medicament->estRemboursePar($d->patient->mutuelle?->actif ? $d->patient->mutuelle_id : null, $l->medicament->mutuellesExcluantes->pluck('id')))
                                                    <x-badge color="rose" size="xs">Non remboursé{{ $d->patient->mutuelle?->actif && $l->medicament->remboursable ? ' par '.$d->patient->mutuelle->nom : '' }}</x-badge>
                                                @endif
                                            </p>
                                            @if(isset($alertesLignes[$l->id]))<p class="mt-1 rounded-md px-2 py-0.5 text-[11px] font-semibold {{ $alertesLignes[$l->id][0]['niveau'] === 'danger' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">⚠ {{ $alertesLignes[$l->id][0]['type'] === 'croisee' ? 'Allergie croisée possible' : 'Allergie' }} : {{ $d->patient->allergies }}</p>@endif
                                            @if($l->posologie || $l->duree)<p class="text-xs text-slate-500">{{ $l->posologie }} {{ $l->duree }}</p>@endif
                                            @if($lot)<p class="text-[11px] text-slate-400">Prochain lot : {{ $lot->numero_lot }} (exp. {{ $lot->date_expiration->format('d/m/Y') }})</p>@endif
                                        </td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ $l->quantite }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ $fmt($l->prixUnitaire()) }}</td>
                                        <td class="px-3 py-3 text-right font-semibold tabular-nums">{{ $fmt($l->totalPrescrit()) }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">{{ $l->quantite_delivree }}@if($l->quantite_delivree > 0)<span class="block text-[11px] text-slate-400">{{ $fmt($l->totalDelivre()) }}</span>@endif</td>
                                        <td class="px-3 py-3 text-right tabular-nums {{ $dispo < $reste ? 'font-bold text-red-600' : 'text-emerald-700' }}">{{ $dispo }}</td>
                                        <td class="px-3 py-3 text-right">
                                            @if($reste > 0 && $ordonnance->estEnAttente())
                                                <input type="number" name="quantites[{{ $l->id }}]" min="0" max="{{ min($reste, $dispo) }}" x-model.number="q[{{ $l->id }}]" value="{{ min($reste, $dispo) }}" class="w-20 rounded-lg border-slate-300 text-right text-sm">
                                            @else
                                                <x-badge color="emerald" size="xs">Complet</x-badge>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right font-bold tabular-nums">
                                            @if($reste > 0 && $ordonnance->estEnAttente())<span x-text="fmt(ligne({{ $l->id }}))">{{ $fmt(min($reste, $dispo) * $l->prixUnitaire()) }}</span>@else<span class="text-slate-300">—</span>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-slate-50 text-sm">
                                <tr><td colspan="7" class="px-4 py-2 text-right font-semibold">Prix total de l'ordonnance (quantités prescrites)</td><td class="px-4 py-2 text-right font-bold tabular-nums">{{ $fmt($ordonnance->montantPrescrit()) }} {{ $devise }}</td></tr>
                                <tr><td colspan="7" class="px-4 py-2 text-right text-slate-600">Déjà délivré (facturé au patient)</td><td class="px-4 py-2 text-right tabular-nums text-slate-600">{{ $fmt($ordonnance->montantDelivre()) }}</td></tr>
                                @if($ordonnance->estEnAttente())
                                    <tr><td colspan="7" class="px-4 py-2 text-right font-bold text-accent-700">Montant de cette délivrance</td><td class="px-4 py-2 text-right text-lg font-extrabold tabular-nums text-accent-700"><span x-text="fmt(montant)">{{ $fmt(collect($quantites)->map(fn ($q, $id) => $q * ($prix[$id] ?? 0))->sum()) }}</span> {{ $devise }}</td></tr>
                                @endif
                            </tfoot>
                        </table>
                    </div>
                    @if($ordonnance->notes)<div class="border-t border-slate-100 px-5 py-3 text-sm text-slate-600"><span class="font-bold">Notes du médecin :</span> {{ $ordonnance->notes }}</div>@endif
                    @if($ordonnance->estEnAttente())
                        @error('allergie')<p class="mx-5 mt-4 rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">{{ $message }}</p>@enderror
                        @if($nonConfirmees !== [])
                            <label class="mx-5 mt-4 flex items-start gap-2 rounded-lg border border-rose-300 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-900"><input type="checkbox" name="verification_allergie" value="1" class="mt-0.5 rounded border-rose-400 text-rose-600">
                                <span>J'ai vérifié l'allergie avec le prescripteur : il maintient le traitement.</span></label>
                        @endif
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4">
                            <p class="text-xs text-slate-500">Une délivrance partielle laisse l'ordonnance ouverte pour le reliquat.</p>
                            <button class="rounded-xl bg-accent-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-accent-700">Valider la délivrance (<span x-text="fmt(montant)">{{ $fmt(collect($quantites)->map(fn ($q, $id) => $q * ($prix[$id] ?? 0))->sum()) }}</span> {{ $devise }})</button>
                        </div>
                    @endif
                </form>
            </x-card>

            @if($ordonnance->mouvements->isNotEmpty())
                <x-card title="Traçabilité des sorties" class="mt-6" :padding="false">
                    <ul class="divide-y divide-slate-100">
                        @foreach($ordonnance->mouvements as $m)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm"><span class="text-xs text-slate-400">{{ $m->created_at->format('d/m H:i') }}</span><span class="flex-1">{{ $m->motif }}</span><span class="font-mono font-bold text-red-600">-{{ $m->quantite }}</span></li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>

        <div class="space-y-6">
            <x-card title="Patient">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Nom</dt><dd class="font-semibold">{{ $d->patient->name }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Code</dt><dd class="font-mono">{{ $d->code_acces }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Âge / sexe</dt><dd>{{ $d->patient->age() !== null ? $d->patient->age().' ans' : '—' }} {{ $d->patient->sexe }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Bloc</dt><dd>{{ $d->bloc?->nom ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Statut dossier</dt><dd><x-badge :color="$d->statut->color()" size="xs">{{ $d->statut->label() }}</x-badge></dd></div>
                    @if($d->patient->assurance_nom)<div class="flex justify-between gap-3"><dt class="text-slate-500">Assurance</dt><dd class="text-right">{{ $d->patient->assuranceResume() }}</dd></div>@endif
                    @if($d->patient->allergies)<div class="rounded-lg bg-rose-50 p-2 text-xs text-rose-800"><strong>Allergies :</strong> {{ $d->patient->allergies }}</div>@endif
                </dl>
            </x-card>
            <x-card title="Récapitulatif financier">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Prix total prescrit</dt><dd class="font-bold tabular-nums">{{ $fmt($ordonnance->montantPrescrit()) }} {{ $devise }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Déjà délivré</dt><dd class="tabular-nums text-emerald-700">{{ $fmt($ordonnance->montantDelivre()) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-100 pt-2"><dt class="text-slate-500">Reste à délivrer</dt><dd class="font-semibold tabular-nums">{{ $fmt($ordonnance->montantRestant()) }}</dd></div>
                </dl>
                <p class="mt-3 text-xs text-slate-500">Les quantités délivrées × prix unitaire sont reprises automatiquement sur la facture du dossier, à la caisse.</p>
            </x-card>
            @if($ordonnance->pharmacien)<x-card title="Délivrance"><p class="text-sm">{{ $ordonnance->pharmacien->name }}@if($ordonnance->delivree_at) · {{ $ordonnance->delivree_at->format('d/m/Y H:i') }}@endif</p></x-card>@endif
        </div>
    </div>
</x-app-layout>
