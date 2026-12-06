<x-app-layout title="Secrétariat" header="Secrétariat — Accueil & orientation">
    <x-page-header title="Accueil & orientation" subtitle="Admissions, triage assisté et remise des dossiers.">
        <a href="{{ route('secretariat.admission') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:opacity-95">Scanner / saisir un code</a>
        <a href="{{ route('secretariat.admission.directe') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Admission directe</a>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Admis aujourd'hui" :value="$stats['admis_jour']" color="brand" />
        <x-stat label="À orienter" :value="$aOrienter->count()" color="violet" hint="Dossiers ouverts en attente d'un bloc" />
        <x-stat label="En attente dans les blocs" :value="$stats['en_attente_bloc']" color="amber" />
        <x-stat label="En cours de traitement" :value="$stats['en_cours']" color="emerald" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Patients à orienter" subtitle="Priorisés par gravité évaluée puis ancienneté" :padding="false" accent="violet">
                @if($aOrienter->isEmpty())
                    <div class="p-5"><x-empty title="Aucun patient à orienter" text="Les dossiers ouverts apparaîtront ici avec la suggestion du moteur de triage." /></div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach($aOrienter as $d)
                            <li class="flex flex-wrap items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('secretariat.dossiers.show', $d) }}" class="font-semibold text-slate-900 hover:text-brand-600">{{ $d->patient->name }}</a>
                                    <span class="ml-2 font-mono text-xs text-slate-400">{{ $d->codeMasque() }}</span>
                                    <p class="text-xs text-slate-500">Admis {{ $d->admitted_at?->diffForHumans() }} · suggestion : <span class="font-semibold text-violet-700">{{ $d->blocSuggere?->nom ?? '—' }}</span></p>
                                </div>
                                @if($d->gravite())<x-badge :color="$d->gravite()->color()" dot>{{ $d->gravite()->label() }}</x-badge>@endif
                                <a href="{{ route('secretariat.dossiers.show', $d) }}" class="rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-violet-700">Orienter</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            <x-card title="Dossiers à remettre" subtitle="Soins terminés : compte-rendu, ordonnance et rendez-vous à remettre au patient" :padding="false" accent="emerald">
                @if($aRemettre->isEmpty())
                    <div class="p-5"><x-empty title="Aucun dossier en attente de remise" /></div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach($aRemettre as $d)
                            <li class="flex flex-wrap items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('secretariat.dossiers.show', $d) }}" class="font-semibold text-slate-900 hover:text-brand-600">{{ $d->patient->name }}</a>
                                    <p class="text-xs text-slate-500">{{ $d->bloc?->nom }} · Dr {{ $d->medecin?->name }} · {{ $d->statut_medical_at?->diffForHumans() }}</p>
                                </div>
                                <x-badge :color="$d->statut->color()" dot>{{ $d->statut->label() }}</x-badge>
                                <a href="{{ route('secretariat.dossiers.show', $d) }}" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Remettre</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            <x-card title="Pré-enregistrements en ligne" subtitle="Patients attendus — à l'arrivée, saisissez leur code d'accès ou leur PIN pour ouvrir le dossier" :padding="false">
                @if($preEnregistres->isEmpty())
                    <div class="p-5"><x-empty title="Aucun pré-enregistrement en attente" /></div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach($preEnregistres as $d)
                            <li class="flex items-center gap-4 px-5 py-2.5 text-sm">
                                <span class="font-mono text-xs text-slate-500">{{ $d->codeMasque() }}</span>
                                <span class="flex-1 font-medium">{{ $d->patient->name }}</span>
                                @if($d->gravite())<x-badge :color="$d->gravite()->color()" size="xs" dot>{{ $d->gravite()->label() }}</x-badge>@endif
                                <span class="text-xs text-slate-400">{{ $d->created_at->diffForHumans() }}</span>
                                <a href="{{ route('secretariat.dossiers.show', $d) }}" class="text-xs font-semibold text-brand-600 hover:underline" title="Code d'accès ou PIN du patient requis">Ouvrir 🔒</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Synoptique des blocs" subtitle="Occupation et médecins en garde" :padding="false">
                <x-slot:actions><a href="{{ route('secretariat.blocs') }}" class="text-xs font-semibold text-brand-600 hover:underline">Cartographie</a></x-slot:actions>
                <ul class="divide-y divide-slate-100">
                    @foreach($blocs as $b)
                        @php $taux = $b->tauxOccupation(); $med = $b->medecinsActifs(); @endphp
                        <li class="px-5 py-3">
                            <div class="flex items-center justify-between text-sm">
                                <span class="font-semibold">{{ $b->nom }}</span>
                                <span class="text-xs text-slate-500">{{ $b->occupation() }}/{{ $b->capacite }} · {{ $med }} méd.</span>
                            </div>
                            <div class="mt-1.5 h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full {{ $taux >= 90 ? 'bg-red-500' : ($taux >= 60 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width: {{ min(100, $taux) }}%"></div></div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
            <x-card title="Clôtures du jour"><p class="text-3xl font-extrabold">{{ $stats['clos_jour'] }}</p><p class="text-xs text-slate-500">dossiers remis et clos aujourd'hui</p></x-card>
        </div>
    </div>
</x-app-layout>
