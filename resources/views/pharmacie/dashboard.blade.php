<x-app-layout title="Pharmacie" header="Pharmacie centrale">
    @php $devise = config('gesthos.devise'); @endphp
    <x-page-header title="Pharmacie centrale" subtitle="Ordonnances à délivrer, alertes de stock et de péremption, traçabilité FEFO.">
        <a href="{{ route('pharmacie.ventes.create') }}" class="rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:opacity-95">Vente au comptoir</a>
        <a href="{{ route('pharmacie.stocks.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Stocks & lots</a>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Ordonnances à délivrer" :value="$ordonnances->count()" color="cyan" :href="route('pharmacie.ordonnances.index')" />
        <x-stat label="Ruptures / sous seuil" :value="$ruptures->count().' / '.$sousSeuil->count()" color="red" :href="route('pharmacie.stocks.index', ['filtre' => 'seuil'])" />
        <x-stat label="Lots périmés / expirants" :value="$perimes->count().' / '.$expirants->count()" color="amber" :href="route('pharmacie.peremptions')" :hint="'Alerte à '.$alerteJours.' jours'" />
        <x-stat label="Valeur du stock" :value="number_format($stats['valeur_stock'], 0, ',', ' ').' '.$devise" color="emerald" :hint="$stats['references'].' références · '.$stats['sorties_jour'].' unités sorties aujourd\'hui'" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Ordonnances en attente" subtitle="Transmises automatiquement par les médecins" :padding="false" accent="accent">
                @if($ordonnances->isEmpty())
                    <div class="p-5"><x-empty title="Aucune ordonnance en attente" /></div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach($ordonnances as $o)
                            <li class="flex flex-wrap items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('pharmacie.ordonnances.show', $o) }}" class="font-semibold text-slate-900 hover:text-brand-600">#{{ $o->id }} · {{ $o->dossier->patient->name }}</a>
                                    <span class="ml-2 font-mono text-xs text-slate-400">{{ $o->dossier->code_acces }}</span>
                                    <p class="text-xs text-slate-500">Dr {{ $o->medecin?->name }} · {{ $o->created_at->diffForHumans() }} · {{ $o->lignes->count() }} ligne(s) : {{ $o->lignes->map(fn ($l) => $l->medicament->nom_molecule.' ×'.$l->quantite.' ('.number_format($l->prixUnitaire(), 0, ',', ' ').')')->implode(', ') }}</p>
                                </div>
                                <span class="text-sm font-bold tabular-nums text-slate-800">{{ number_format($o->montantPrescrit(), 0, ',', ' ') }} {{ $devise }}</span>
                                <x-badge :color="$o->statutColor()">{{ $o->statutLabel() }}</x-badge>
                                <a href="{{ route('pharmacie.ordonnances.show', $o) }}" class="rounded-lg bg-accent-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-accent-700">Délivrer</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            <x-card title="Derniers mouvements" :padding="false">
                <x-slot:actions><a href="{{ route('pharmacie.mouvements.index') }}" class="text-xs font-semibold text-brand-600 hover:underline">Historique complet</a></x-slot:actions>
                <ul class="divide-y divide-slate-100">
                    @foreach($mouvements as $m)
                        <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                            <x-badge :color="$m->typeColor()" size="xs">{{ $m->typeLabel() }}</x-badge>
                            <span class="flex-1 truncate"><span class="font-semibold">{{ $m->medicament->nom_molecule }}</span> <span class="text-slate-500">{{ $m->motif }}</span></span>
                            <span class="font-mono font-bold tabular-nums {{ in_array($m->type_mouvement, ['entree', 'retour'], true) ? 'text-emerald-600' : 'text-red-600' }}">{{ $m->sign() }}{{ abs($m->quantite) }}</span>
                            <span class="text-xs text-slate-400">{{ $m->created_at->format('d/m H:i') }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Ventes au comptoir" :subtitle="$ventesAPayer > 0 ? $ventesAPayer.' en attente de paiement à la caisse' : 'Médicaments sans ordonnance'" :padding="false" accent="emerald">
                <x-slot:actions><a href="{{ route('pharmacie.ventes.index') }}" class="text-xs font-semibold text-brand-600 hover:underline">Toutes</a></x-slot:actions>
                <ul class="divide-y divide-slate-100">
                    @forelse($ventesARemettre as $v)
                        <li class="flex items-center gap-3 px-5 py-2.5 text-sm"><div class="min-w-0 flex-1"><a href="{{ route('pharmacie.ventes.show', $v) }}" class="font-semibold hover:text-brand-600">{{ $v->client_nom }}</a>
                            <p class="text-xs text-slate-500">{{ $v->numero }} · payée {{ $v->payee_at?->diffForHumans() }}</p></div>
                            <a href="{{ route('pharmacie.ventes.show', $v) }}" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Remettre</a></li>
                    @empty
                        <li class="px-5 py-4 text-sm text-slate-500">Aucun client n'attend ses médicaments. <a href="{{ route('pharmacie.ventes.create') }}" class="font-semibold text-brand-600 hover:underline">Nouvelle vente</a></li>
                    @endforelse
                </ul>
            </x-card>
            <x-card title="Alertes de stock" :padding="false" accent="red">
                <ul class="divide-y divide-slate-100">
                    @foreach($ruptures as $m)<li class="flex items-center justify-between px-5 py-2.5 text-sm"><a href="{{ route('pharmacie.stocks.show', $m) }}" class="font-medium hover:text-brand-600">{{ $m->libelle() }}</a><x-badge color="red" size="xs">Rupture</x-badge></li>@endforeach
                    @foreach($sousSeuil as $m)<li class="flex items-center justify-between px-5 py-2.5 text-sm"><a href="{{ route('pharmacie.stocks.show', $m) }}" class="font-medium hover:text-brand-600">{{ $m->libelle() }}</a><x-badge color="amber" size="xs">{{ $m->qte_stock_centrale }} / seuil {{ $m->seuil_alerte_rupture }}</x-badge></li>@endforeach
                    @if($ruptures->isEmpty() && $sousSeuil->isEmpty())<li class="px-5 py-4 text-sm text-slate-500">Aucune alerte : tous les stocks sont au-dessus des seuils.</li>@endif
                </ul>
            </x-card>
            <x-card title="Péremptions" :padding="false" accent="amber">
                <x-slot:actions><a href="{{ route('pharmacie.peremptions') }}" class="text-xs font-semibold text-brand-600 hover:underline">Gérer</a></x-slot:actions>
                <ul class="divide-y divide-slate-100">
                    @foreach($perimes as $l)<li class="flex items-center justify-between px-5 py-2.5 text-sm"><span><span class="font-medium">{{ $l->medicament->nom_molecule }}</span> <span class="text-xs text-slate-400">lot {{ $l->numero_lot }} · {{ $l->quantite }} u.</span></span><x-badge color="red" size="xs">Périmé {{ $l->date_expiration->format('d/m/Y') }}</x-badge></li>@endforeach
                    @foreach($expirants as $l)<li class="flex items-center justify-between px-5 py-2.5 text-sm"><span><span class="font-medium">{{ $l->medicament->nom_molecule }}</span> <span class="text-xs text-slate-400">lot {{ $l->numero_lot }} · {{ $l->quantite }} u.</span></span><x-badge :color="$l->joursAvantPeremption() <= 30 ? 'orange' : 'amber'" size="xs">J-{{ $l->joursAvantPeremption() }}</x-badge></li>@endforeach
                    @if($perimes->isEmpty() && $expirants->isEmpty())<li class="px-5 py-4 text-sm text-slate-500">Aucun lot périmé ni proche de péremption.</li>@endif
                </ul>
            </x-card>
        </div>
    </div>
</x-app-layout>
