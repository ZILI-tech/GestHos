<x-app-layout title="Espace médecin" :header="'Espace médecin'.($bloc ? ' — '.$bloc->nom : '')">
    <x-page-header :title="'Dr '.$medecin->name" :subtitle="$bloc ? 'Bloc '.$bloc->nom.' · '.$bloc->occupation().'/'.$bloc->capacite.' patients présents · '.$bloc->medecinsActifs().' médecin(s) en garde' : 'Aucun bloc affecté : contactez la direction.'">
        @if(! $stats['garde'])
            <form method="POST" action="{{ route('garde.pointer') }}">@csrf<button class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Pointer ma prise de garde</button></form>
        @else
            <x-badge color="emerald" size="md" dot>En garde depuis {{ $stats['garde']->arrivee_at->format('H:i') }}</x-badge>
        @endif
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat label="En attente dans le bloc" :value="$stats['attente']" color="violet" hint="Patients orientés, non pris en charge" />
        <x-stat label="Mes patients en cours" :value="$stats['en_cours']" color="brand" />
        <x-stat label="Traités aujourd'hui" :value="$stats['traites_jour']" color="emerald" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="File d'attente priorisée" subtitle="Triée par gravité évaluée puis par ancienneté d'orientation" :padding="false" accent="violet">
                @if($fileAttente->isEmpty())
                    <div class="p-5"><x-empty title="Aucun patient en attente" text="Les patients orientés vers votre bloc par le secrétariat apparaîtront ici avec une notification." /></div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach($fileAttente as $d)
                            <li class="flex flex-wrap items-start gap-4 px-5 py-4 {{ $d->gravite()?->weight() >= 4 ? 'bg-red-50/60' : '' }}">
                                <span class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-slate-900 text-sm font-bold text-white">{{ $loop->iteration }}</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('medecin.dossiers.show', $d) }}" class="font-bold text-slate-900 hover:text-brand-600">{{ $d->patient->name }}</a>
                                        <span class="text-xs text-slate-400">{{ $d->patient->age() !== null ? $d->patient->age().' ans' : '' }} {{ $d->patient->sexe }}</span>
                                        @if($d->gravite())<x-badge :color="$d->gravite()->color()" size="xs" dot>{{ $d->gravite()->label() }}</x-badge>@endif
                                        @if($d->mode_admission === 'urgence')<x-badge color="red" size="xs">Urgence</x-badge>@endif
                                    </div>
                                    <p class="mt-1 line-clamp-2 text-sm text-slate-600">{{ $d->symptomesTexte() ?: $d->motif_admission }}</p>
                                    <p class="mt-1 text-xs text-slate-400">Attend depuis {{ $d->dureeAttente() }} · {{ $d->code_acces }}</p>
                                </div>
                                <form method="POST" action="{{ route('medecin.dossiers.prendre', $d) }}">@csrf<button class="rounded-lg bg-brand-600 px-3 py-2 text-xs font-bold text-white hover:bg-brand-700">Prendre en charge</button></form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            <x-card title="Mes patients en cours de traitement" :padding="false" accent="brand">
                @if($mesPatients->isEmpty())
                    <div class="p-5"><x-empty title="Aucun patient en cours" /></div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach($mesPatients as $d)
                            <li class="flex items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('medecin.dossiers.show', $d) }}" class="font-semibold text-slate-900 hover:text-brand-600">{{ $d->patient->name }}</a>
                                    <p class="text-xs text-slate-500">Pris en charge {{ $d->taken_at?->diffForHumans() }} · {{ $d->diagnostic ?: 'diagnostic à renseigner' }}</p>
                                </div>
                                @if($d->gravite())<x-badge :color="$d->gravite()->color()" size="xs">{{ $d->gravite()->label() }}</x-badge>@endif
                                <a href="{{ route('medecin.dossiers.show', $d) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ouvrir</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Rendez-vous du jour" :subtitle="$rdvJour->isEmpty() ? 'Aucun rendez-vous aujourd\'hui' : 'Patient arrivé : ouvrez la consultation du rendez-vous'" :padding="false" accent="brand">
                @if($rdvJour->isNotEmpty())
                    <ul class="divide-y divide-slate-100">
                        @foreach($rdvJour as $r)
                            <li class="flex items-center gap-3 px-5 py-3 text-sm">
                                <span class="w-12 shrink-0 text-base font-extrabold tabular-nums text-slate-900">{{ $r->date_prevue->format('H:i') }}</span>
                                <div class="min-w-0 flex-1"><a href="{{ route('medecin.dossiers.show', $r->dossier) }}" class="font-semibold hover:text-brand-600">{{ $r->dossier->patient->name }}</a><p class="text-xs text-slate-500">{{ $r->rangLibelle() }} · {{ $r->dossier->code_acces }}</p></div>
                                <form method="POST" action="{{ route('medecin.dossiers.rdv.honorer', [$r->dossier, $r]) }}">@csrf<button class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Patient présent</button></form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
            @if($rdvAbsents->isNotEmpty())
                <x-card title="Patients absents à leur rendez-vous" subtitle="Reprogrammez (2 fois au plus) ou clôturez après 3 absences" :padding="false" accent="red">
                    <ul class="divide-y divide-slate-100">
                        @foreach($rdvAbsents as $r)
                            <li class="flex items-center gap-3 px-5 py-3 text-sm">
                                <div class="min-w-0 flex-1"><a href="{{ route('medecin.dossiers.show', $r->dossier) }}#rendez-vous" class="font-semibold hover:text-brand-600">{{ $r->dossier->patient->name }}</a>
                                    <p class="text-xs text-slate-500">{{ $r->rangLibelle() }} du {{ $r->date_prevue->format('d/m/Y à H:i') }}</p></div>
                                <x-badge :color="$r->suiviArrete() ? 'red' : 'amber'" size="xs">{{ $r->suiviArrete() ? '3e absence' : 'À reprogrammer '.($r->reprogrammation + 1).'/'.\App\Models\RendezVous::REPROGRAMMATIONS_MAX }}</x-badge>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
            @if($resultatsRecents->isNotEmpty())
                <x-card title="Résultats publiés (24 h)" :padding="false" accent="amber">
                    <ul class="divide-y divide-slate-100">
                        @foreach($resultatsRecents as $ex)
                            <li class="px-5 py-3 text-sm"><a href="{{ route('medecin.dossiers.show', $ex->dossier) }}" class="font-semibold hover:text-brand-600">{{ $ex->libelle }}</a><p class="text-xs text-slate-500">{{ $ex->dossier->patient->name }} · {{ $ex->publiee_at->diffForHumans() }}</p></li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
            <x-card title="Patients en suivi" subtitle="Guéris, rendez-vous de contrôle" :padding="false">
                @if($enSuivi->isEmpty())
                    <div class="p-5 text-sm text-slate-500">Aucun patient en suivi.</div>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach($enSuivi as $d)
                            <li class="px-5 py-3 text-sm"><a href="{{ route('medecin.dossiers.show', $d) }}" class="font-semibold hover:text-brand-600">{{ $d->patient->name }}</a><p class="text-xs text-slate-500">RDV {{ $d->prochain_rdv?->format('d/m/Y H:i') ?? 'à fixer' }}</p></li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>
    </div>
</x-app-layout>
