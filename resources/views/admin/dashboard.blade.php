<x-app-layout title="Supervision" header="Console de supervision — Direction">
    @php $devise = config('gesthos.devise'); @endphp
    <x-page-header title="Supervision globale" subtitle="Statistiques consolidées de l'établissement, filtrables par bloc, médecin et période.">
        <a href="{{ route('admin.personnel.index') }}" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-800">+ Créer un compte</a>
        <a href="{{ route('admin.blocs.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Gérer les blocs</a>
    </x-page-header>

    @include('partials.alertes-caisse')

    @foreach($aValider['urgentes'] as $u)
        <a href="{{ route('admin.absences.index', ['demande' => $u->id]) }}#demande-{{ $u->id }}" class="mb-3 flex flex-wrap items-center gap-3 rounded-2xl border-2 border-red-400 bg-red-600 px-5 py-3 text-white shadow-lg hover:bg-red-700">
            <span class="relative flex h-3 w-3"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white opacity-75"></span><span class="relative inline-flex h-3 w-3 rounded-full bg-white"></span></span>
            <span class="text-sm font-extrabold uppercase tracking-wide">Permission urgente</span>
            <span class="text-sm">{{ $u->user->name }} · {{ $u->natureLabel() }} · {{ $u->periodeLibelle() }} ({{ $u->echeanceLibelle() }})</span>
            <span class="ml-auto rounded-lg bg-white px-3 py-1 text-xs font-bold text-red-700">Décider maintenant →</span>
        </a>
    @endforeach

    @if($aValider['paies']->isNotEmpty() || $aValider['avances'] || $aValider['absences'] > $aValider['urgentes']->count())
        <div class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <span class="font-bold">À valider :</span>
            @foreach($aValider['paies'] as $p)<a href="{{ route('admin.paie.show', $p) }}" class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-600">Paie {{ $p->deMois() }}</a>@endforeach
            @if($aValider['avances'])<a href="{{ route('admin.avances.index') }}" class="rounded-lg border border-amber-400 bg-white px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-100">{{ $aValider['avances'] }} demande(s) d'avance sur salaire</a>@endif
            @if($aValider['absences'] > $aValider['urgentes']->count())<a href="{{ route('admin.absences.index') }}" class="rounded-lg border border-amber-400 bg-white px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-100">{{ $aValider['absences'] - $aValider['urgentes']->count() }} demande(s) de congé ou de permission</a>@endif
        </div>
    @endif

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-card">
        <div><label class="text-xs font-bold text-slate-500">Période</label><select name="periode" class="mt-1 block rounded-lg border-slate-300 text-sm">@foreach(['jour' => 'Aujourd\'hui', 'semaine' => 'Cette semaine', 'mois' => 'Ce mois', 'annee' => 'Cette année', 'tout' => 'Tout'] as $k => $l)<option value="{{ $k }}" @selected($periode === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="text-xs font-bold text-slate-500">Bloc</label><select name="bloc_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">Tous</option>@foreach($blocs as $b)<option value="{{ $b->id }}" @selected(($filtres['bloc_id'] ?? null) == $b->id)>{{ $b->nom }}</option>@endforeach</select></div>
        <div><label class="text-xs font-bold text-slate-500">Médecin traitant</label><select name="medecin_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">Tous</option>@foreach($medecins as $m)<option value="{{ $m->id }}" @selected(($filtres['medecin_id'] ?? null) == $m->id)>Dr {{ $m->name }}</option>@endforeach</select></div>
        <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-bold text-white">Appliquer</button>
        @if(array_filter($filtres))<a href="{{ route('admin.dashboard') }}" class="text-sm text-slate-500 hover:underline">Réinitialiser</a>@endif
    </form>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Patients (dossiers)" :value="$stats['total']" color="brand" :hint="$stats['attente'].' en attente · '.$stats['en_cours'].' en cours'" />
        <x-stat label="Guéris / libérés" :value="$stats['gueris']" color="emerald" :hint="$stats['en_suivi'].' en suivi'" />
        <x-stat label="Décès" :value="$stats['decedes']" color="red" />
        <x-stat label="Délai moyen d'attente" :value="$delaiMoyen !== null ? round($delaiMoyen).' min' : '—'" color="amber" hint="Orientation → prise en charge" />
        <x-stat label="Recettes encaissées" :value="number_format($stats['recettes'], 0, ',', ' ').' '.$devise" color="emerald" :hint="'Impayés : '.number_format($stats['impayes'], 0, ',', ' ')" :href="route('compta.dashboard')" />
        <x-stat label="Personnel actif" :value="$stats['personnel']" color="violet" :hint="$stats['en_garde'].' en garde actuellement'" :href="route('admin.gardes')" />
        <x-stat label="Ruptures pharmacie" :value="$stats['ruptures']" :color="$stats['ruptures'] ? 'red' : 'slate'" :href="route('pharmacie.dashboard')" />
        <x-stat label="Prédiction d'affluence" value="→" color="cyan" hint="Analyse des flux et planning de garde" :href="route('admin.affluence')" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Répartition par statut">
                @php $total = max(1, $stats['total']); @endphp
                <div class="flex h-4 overflow-hidden rounded-full bg-slate-100">
                    @foreach(\App\Enums\StatutDossier::cases() as $s)@php $n = $parStatut[$s->value] ?? 0; @endphp @if($n)<div class="bg-{{ $s->color() }}-500" style="width: {{ $n / $total * 100 }}%" title="{{ $s->label() }} : {{ $n }}"></div>@endif @endforeach
                </div>
                <div class="mt-3 flex flex-wrap gap-2">@foreach(\App\Enums\StatutDossier::cases() as $s)<x-badge :color="$s->color()" size="xs" dot>{{ $s->label() }} · {{ $parStatut[$s->value] ?? 0 }}</x-badge>@endforeach</div>
            </x-card>

            <x-card title="Activité par bloc" :padding="false">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Bloc</th><th class="px-5 py-3 text-right">Dossiers (période)</th><th class="px-5 py-3 text-right">Présents</th><th class="px-5 py-3">Occupation</th><th class="px-5 py-3 text-right">Médecins</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($blocs as $b)@php $taux = $b->tauxOccupation(); @endphp
                                <tr class="hover:bg-slate-50"><td class="px-5 py-3"><a href="{{ route('admin.blocs.show', $b) }}" class="font-semibold hover:text-brand-600">{{ $b->nom }}</a></td><td class="px-5 py-3 text-right tabular-nums">{{ $parBloc[$b->id] ?? 0 }}</td><td class="px-5 py-3 text-right tabular-nums">{{ $b->occupation() }}/{{ $b->capacite }}</td><td class="px-5 py-3"><div class="h-2 w-32 rounded-full bg-slate-100"><div class="h-2 rounded-full {{ $taux >= 90 ? 'bg-red-500' : ($taux >= 60 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width: {{ min(100, $taux) }}%"></div></div></td><td class="px-5 py-3 text-right tabular-nums">{{ $b->medecinsActifs() }}/{{ $b->medecins_count }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>

            <x-card title="Activité par médecin traitant" :padding="false">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Médecin</th><th class="px-5 py-3">Bloc</th><th class="px-5 py-3 text-right">Dossiers</th><th class="px-5 py-3 text-right">En cours</th><th class="px-5 py-3 text-right">Guéris</th><th class="px-5 py-3 text-right">En suivi</th><th class="px-5 py-3 text-right">Décès</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($parMedecin as $r)
                                <tr class="hover:bg-slate-50"><td class="px-5 py-3 font-semibold">Dr {{ $r->medecin?->name ?? '—' }}</td><td class="px-5 py-3 text-slate-500">{{ $r->medecin?->bloc?->nom ?? '—' }}</td><td class="px-5 py-3 text-right font-bold tabular-nums">{{ $r->n }}</td><td class="px-5 py-3 text-right tabular-nums">{{ $r->en_cours }}</td><td class="px-5 py-3 text-right tabular-nums text-emerald-700">{{ $r->gueris }}</td><td class="px-5 py-3 text-right tabular-nums text-amber-700">{{ $r->suivi }}</td><td class="px-5 py-3 text-right tabular-nums text-red-700">{{ $r->decedes }}</td></tr>
                            @empty
                                <tr><td colspan="7" class="px-5 py-6 text-center text-slate-500">Aucun dossier pris en charge sur la période.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>

        <div class="space-y-6">
        <x-card title="Pathologies les plus fréquentes" :subtitle="'Codification CIM-11 · '.$totalCodes.' dossier(s) codé(s) sur la période'" :padding="false">
            <ul class="divide-y divide-slate-100">
                @forelse($pathologies as $p)
                    <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                        <span class="rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-indigo-700">{{ $p->code_cim }}</span>
                        <span class="min-w-0 flex-1 truncate text-slate-700">{{ $p->libelle ?: '—' }}</span>
                        <span class="font-bold tabular-nums">{{ $p->n }}</span>
                    </li>
                @empty
                    <li class="px-5 py-4 text-sm text-slate-500">Aucun diagnostic codé sur la période. Les médecins codent le diagnostic depuis le dossier patient.</li>
                @endforelse
            </ul>
        </x-card>
        <x-card title="Journal d'activité" subtitle="Derniers événements, tous blocs" :padding="false">
            <x-slot:actions><a href="{{ route('admin.journal') }}" class="text-xs font-semibold text-brand-600 hover:underline">Journal complet</a></x-slot:actions>
            <ul class="divide-y divide-slate-100">
                @foreach($journal as $j)
                    <li class="flex gap-3 px-5 py-2.5 text-xs">
                        <span class="mt-1 h-2 w-2 flex-shrink-0 rounded-full bg-{{ $j->color() }}-500"></span>
                        <div class="min-w-0"><p class="text-slate-700">{{ $j->description }}</p><p class="text-slate-400">{{ $j->created_at->format('d/m H:i:s') }}@if($j->bloc) · {{ $j->bloc->nom }}@endif @if($j->user) · {{ $j->user->name }}@endif</p></div>
                    </li>
                @endforeach
            </ul>
        </x-card>
        </div>
    </div>
</x-app-layout>
