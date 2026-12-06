<x-app-layout title="Caisse" header="Caisse & facturation">
    @php $devise = config('gesthos.devise'); @endphp
    <x-page-header :title="'Caisse — '.$caissier->name" subtitle="Facturation unifiée, tiers-payant et encaissements multi-modes.">
        @if($session)<x-badge color="emerald" size="md" dot>Session ouverte depuis {{ $session->ouverte_at->format('H:i') }}</x-badge>
            <a href="#fermeture" class="rounded-lg bg-red-600 px-3 py-2 text-sm font-bold text-white hover:bg-red-700">Fermer la caisse</a>@else<x-badge color="red" size="md" dot>Caisse fermée</x-badge>@endif
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Encaissé aujourd'hui" :value="number_format($stats['encaisse_jour'], 0, ',', ' ').' '.$devise" color="emerald" />
        <x-stat label="Dossiers à facturer" :value="$stats['a_facturer']" color="brand" :href="route('caisse.a-facturer')" />
        <x-stat label="Factures impayées" :value="$stats['impayees']" color="amber" :hint="'Reste dû : '.number_format($stats['reste_du'], 0, ',', ' ').' '.$devise" :href="route('caisse.factures.index', ['statut' => 'emise'])" />
        <x-stat label="Factures émises aujourd'hui" :value="$stats['factures_jour']" color="violet" hint="Suivi payé / soldé / reste par patient →" :href="route('caisse.suivi')" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Dossiers à facturer" subtitle="Soins terminés et nouveaux actes (médicaments délivrés, examens…) à encaisser" :padding="false" accent="brand">
                <x-slot:actions><a href="{{ route('caisse.a-facturer') }}" class="text-xs font-semibold text-brand-600 hover:underline">Tout voir</a></x-slot:actions>
                @if($aFacturer->isEmpty())<div class="p-5"><x-empty title="Aucun dossier à facturer" /></div>@else
                    <ul class="divide-y divide-slate-100">
                        @foreach($aFacturer as $d)
                            <li class="flex flex-wrap items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1"><span class="font-semibold">{{ $d->patient->name }}</span> <span class="font-mono text-xs text-slate-400">{{ $d->code_acces }}</span>@if($d->gravite()) <x-badge :color="$d->gravite()->color()" size="xs" dot>{{ $d->gravite()->label() }}</x-badge>@endif<p class="text-xs text-slate-500">{{ $d->bloc?->nom }} · Dr {{ $d->medecin?->name }} · {{ $d->statut->label() }}@if($d->patient->assurance_nom) · {{ $d->patient->assuranceResume() }}@endif</p>
                                    @if($d->a_facturer_depuis && $d->factures()->where('statut', '!=', 'annulee')->exists())<p class="mt-0.5 text-xs font-semibold text-amber-700">Nouveaux actes depuis le {{ $d->a_facturer_depuis->format('d/m à H:i') }} — à ajouter à sa facture</p>@endif</div>
                                <form method="POST" action="{{ route('caisse.facturer', $d) }}">@csrf<button class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-brand-700">{{ $d->a_facturer_depuis && $d->factures()->where('statut', '!=', 'annulee')->exists() ? 'Ajouter les nouveaux actes' : 'Générer la facture' }}</button></form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            @php $ventesComptoir = $impayees->filter(fn ($f) => $f->estComptoir()); @endphp
            @if($ventesComptoir->isNotEmpty())
                <x-card title="Ventes de la pharmacie à encaisser" subtitle="Médicaments vendus au comptoir, sans ordonnance : encaissez, la pharmacie remet ensuite les médicaments." :padding="false" accent="emerald">
                    <ul class="divide-y divide-slate-100">
                        @foreach($ventesComptoir as $f)
                            <li class="flex flex-wrap items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1"><a href="{{ route('caisse.factures.show', $f) }}" class="font-semibold hover:text-brand-600">{{ $f->nomClient() }}</a> <span class="font-mono text-xs text-slate-400">{{ $f->reference() }}</span>
                                    <p class="text-xs text-slate-500">Préparée {{ $f->emise_at?->diffForHumans() }} par {{ $f->emetteur?->name ?? 'la pharmacie' }} · {{ $f->numero }}</p></div>
                                <span class="text-sm font-bold tabular-nums">{{ number_format($f->resteDu(), 0, ',', ' ') }} {{ $devise }}</span>
                                <a href="{{ route('caisse.factures.show', $f) }}" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Encaisser</a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @php $facturesDossiers = $impayees->reject(fn ($f) => $f->estComptoir()); @endphp
            <x-card title="Factures à encaisser" :padding="false" accent="amber">
                @if($facturesDossiers->isEmpty())<div class="p-5"><x-empty title="Aucune facture impayée" /></div>@else
                    <ul class="divide-y divide-slate-100">
                        @foreach($facturesDossiers as $f)
                            <li class="flex flex-wrap items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1"><a href="{{ route('caisse.factures.show', $f) }}" class="font-semibold hover:text-brand-600">{{ $f->numero }}</a> · {{ $f->nomClient() }}@if($f->estComptoir()) <x-badge color="teal" size="xs">Comptoir</x-badge>@endif<p class="text-xs text-slate-500">Émise {{ $f->emise_at?->diffForHumans() }} · payé {{ number_format($f->montant_paye, 0, ',', ' ') }} · reste dû <span class="font-bold text-slate-800">{{ number_format($f->resteDu(), 0, ',', ' ') }} {{ $devise }}</span></p></div>
                                <x-badge :color="$f->statutColor()" size="xs">{{ $f->statutLabel() }}</x-badge>
                                <a href="{{ route('caisse.factures.show', $f) }}" class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-600">Encaisser</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
            @if($session)
                <x-card title="Ma session de caisse" subtitle="Votre service du jour : fond de départ, encaissements, puis comptage à la fermeture." accent="emerald">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Ouverte</dt><dd>{{ $session->ouverte_at->format('d/m H:i') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Fond initial</dt><dd>{{ number_format($session->fond_initial, 0, ',', ' ') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Encaissé</dt><dd class="font-bold">{{ number_format($session->total_encaisse, 0, ',', ' ') }} {{ $devise }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Paiements</dt><dd>{{ $session->paiements->count() }}</dd></div>
                        @foreach($session->totauxParMode() as $mode => $t)<div class="flex justify-between text-xs"><dt class="text-slate-400">{{ \App\Models\Paiement::MODES[$mode] ?? $mode }}</dt><dd>{{ number_format($t, 0, ',', ' ') }}</dd></div>@endforeach
                        <div class="flex justify-between border-t border-slate-100 pt-2"><dt class="text-slate-500">Espèces théoriques</dt><dd class="font-bold">{{ number_format($session->especesTheoriques(), 0, ',', ' ') }}</dd></div>
                    </dl>
                    <form method="POST" action="{{ route('caisse.session.fermer') }}" id="fermeture" class="mt-4 scroll-mt-24 space-y-2 rounded-xl border-2 border-red-200 bg-red-50/50 p-3"
                          onsubmit="return confirm('Fermer la caisse ? Aucun encaissement ne sera plus possible jusqu\'à la prochaine ouverture.')">
                        @csrf
                        <p class="text-sm font-bold text-red-800">Fermeture de caisse (fin de service)</p>
                        <p class="text-xs text-slate-600">Comptez les espèces du tiroir et saisissez le montant : GestHos calcule l'écart avec les espèces théoriques ({{ number_format($session->especesTheoriques(), 0, ',', ' ') }} {{ $devise }}).</p>
                        <input type="number" step="1" min="0" name="montant_compte" placeholder="Espèces comptées" required class="w-full rounded-lg border-slate-300 text-sm">
                        <input name="notes" placeholder="Notes de clôture (facultatif)" class="w-full rounded-lg border-slate-300 text-sm">
                        <button class="w-full rounded-lg bg-red-600 px-3 py-2.5 text-sm font-bold text-white hover:bg-red-700">Fermer la caisse</button>
                    </form>
                </x-card>
            @else
                <x-card title="Ouvrir la caisse" accent="red">
                    <p class="text-sm text-slate-600">Aucun encaissement n'est possible sans session ouverte.</p>
                    <form method="POST" action="{{ route('caisse.session.ouvrir') }}" class="mt-3 space-y-2">
                        @csrf
                        <input type="number" step="0.01" min="0" name="fond_initial" value="0" required class="w-full rounded-lg border-slate-300 text-sm" placeholder="Fond de caisse initial">
                        <button class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Ouvrir la session</button>
                    </form>
                </x-card>
            @endif
            @if($session && $session->paiements->isNotEmpty())
                <x-card title="Derniers encaissements" :padding="false">
                    <ul class="divide-y divide-slate-100">
                        @foreach($session->paiements->sortByDesc('created_at')->take(8) as $p)
                            <li class="flex items-center justify-between gap-2 px-5 py-2.5 text-sm"><div><a href="{{ route('caisse.recus.show', $p) }}" class="font-mono text-xs hover:text-brand-600">{{ $p->numero_recu }}</a><p class="text-xs text-slate-500">{{ $p->facture->nomClient() }} · {{ $p->modeLabel() }}</p></div><span class="font-bold tabular-nums">{{ number_format($p->montant, 0, ',', ' ') }}</span></li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    </div>
</x-app-layout>
