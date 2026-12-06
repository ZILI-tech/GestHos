<x-app-layout title="Mon espace patient" header="Mon espace">
    <x-page-header :title="'Bonjour, '.$user->name" subtitle="Suivez votre prise en charge en temps réel.">
        @if(! $dossier)
            <a href="{{ route('patient.symptomes.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:opacity-95">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                Déclarer mes symptômes
            </a>
        @endif
    </x-page-header>

    @if(! $user->profilComplet())
        <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="text-sm text-amber-900"><span class="font-bold">Profil incomplet.</span> Téléphone, date de naissance et sexe accélèrent votre admission et sécurisent votre prise en charge.</div>
            <a href="{{ route('patient.profil.edit') }}" class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-700">Compléter</a>
        </div>
    @endif

    @if($dossier)
        @php $statut = $dossier->statut; $step = $statut->step(); @endphp
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                {{-- Frise du parcours --}}
                <x-card title="Mon parcours" :subtitle="'Dossier '.$dossier->code_acces.' · ouvert le '.$dossier->created_at->format('d/m/Y à H:i')" accent="brand">
                    <x-slot:actions><x-badge :color="$statut->color()" size="md" dot>{{ $statut->label() }}</x-badge></x-slot:actions>
                    @php
                        $etapes = [
                            [1, 'Pré-enregistrement', 'Symptômes déclarés, code généré', $dossier->created_at],
                            [2, 'Accueil secrétariat', 'Dossier ouvert', $dossier->admitted_at],
                            [3, 'Orientation', $dossier->bloc ? 'Bloc '.$dossier->bloc->nom : 'Bloc en cours d\'attribution', $dossier->oriented_at],
                            [4, 'Prise en charge', $dossier->medecin ? 'Dr '.$dossier->medecin->name : 'En attente d\'un médecin', $dossier->taken_at],
                            [5, 'Fin des soins', $statut->step() >= 5 ? $statut->label() : 'Statut à qualifier par le médecin', $statut->step() >= 5 ? $dossier->statut_medical_at : null],
                            [6, 'Remise du dossier', $statut === \App\Enums\StatutDossier::Clos ? 'Dossier clos'
                                : ($dossier->estRemis() ? 'Dossier remis — suivi en cours'.($dossier->prochain_rdv ? ', prochain rendez-vous le '.$dossier->prochain_rdv->format('d/m à H:i') : '')
                                : ($dossier->peutEtreRemis() ? 'À retirer au secrétariat' : 'Au secrétariat')),
                                ($statut === \App\Enums\StatutDossier::Clos || $dossier->estRemis()) ? ($dossier->remis_at ?? $dossier->closed_at) : null],
                        ];
                    @endphp
                    <ol class="relative space-y-4">
                        @foreach($etapes as [$n, $titre, $detail, $date])
                            @php
                                // Étape 6 : faite quand le dossier de sortie a été remis (le « guéri en suivi » reste actif) ou clos
                                $fait = $n < 6 ? $step >= $n : ($statut === \App\Enums\StatutDossier::Clos || $dossier->estRemis());
                                $courant = $step === $n && ! $fait;
                            @endphp
                            <li class="flex gap-4">
                                <div class="flex flex-col items-center">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold {{ $fait ? 'bg-emerald-500 text-white' : ($step + 1 === $n ? 'bg-brand-600 text-white ring-4 ring-brand-100 animate-pulse' : 'bg-slate-100 text-slate-400') }}">
                                        @if($fait)<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>@else{{ $n }}@endif
                                    </span>
                                    @if(! $loop->last)<span class="mt-1 w-px flex-1 {{ $fait ? 'bg-emerald-300' : 'bg-slate-200' }}"></span>@endif
                                </div>
                                <div class="pb-2">
                                    <p class="text-sm font-bold {{ $fait ? 'text-slate-900' : 'text-slate-500' }}">{{ $titre }}</p>
                                    <p class="text-xs text-slate-500">{{ $detail }}@if($date) · {{ $date->format('d/m H:i') }}@endif</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </x-card>

                {{-- Symptômes déclarés --}}
                <x-card title="Symptômes déclarés">
                    <x-slot:actions>
                        @if(in_array($statut, [\App\Enums\StatutDossier::PreEnregistre, \App\Enums\StatutDossier::Admis], true))
                            <a href="{{ route('patient.symptomes.create') }}" class="text-xs font-semibold text-brand-600 hover:underline">+ Ajouter</a>
                        @endif
                    </x-slot:actions>
                    <ul class="divide-y divide-slate-100">
                        @foreach($dossier->symptomes as $s)
                            <li class="flex items-start justify-between gap-4 py-3">
                                <div>
                                    <p class="text-sm text-slate-800">{{ $s->description }}</p>
                                    <p class="mt-1 text-xs text-slate-400">Déclaré le {{ $s->created_at->format('d/m/Y H:i') }}@if($s->date_apparition) · apparu le {{ $s->date_apparition->format('d/m/Y') }}@endif · {{ $s->source === 'dictee' ? 'dictée vocale' : 'saisie' }}</p>
                                </div>
                                <x-badge :color="$s->gravite->color()">{{ $s->gravite->label() }}</x-badge>
                            </li>
                        @endforeach
                    </ul>
                </x-card>

                {{-- Dossier de sortie --}}
                @if($dossier->compte_rendu || $dossier->ordonnances->isNotEmpty() || $dossier->examens->isNotEmpty() || $dossier->prochain_rdv)
                    <x-card title="Mon dossier de sortie" accent="emerald">
                        <x-slot:actions><a href="{{ route('patient.dossiers.show', $dossier) }}" class="text-xs font-semibold text-brand-600 hover:underline">Voir le détail</a></x-slot:actions>
                        <div class="grid gap-4 sm:grid-cols-3 text-sm">
                            <div class="rounded-xl bg-slate-50 p-4">
                                <p class="text-xs font-bold uppercase text-slate-500">Prochain rendez-vous</p>
                                <p class="mt-1 font-semibold text-slate-900">{{ $dossier->prochain_rdv?->format('d/m/Y à H:i') ?? '—' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-4">
                                <p class="text-xs font-bold uppercase text-slate-500">Ordonnances</p>
                                <p class="mt-1 font-semibold text-slate-900">{{ $dossier->ordonnances->count() }} · {{ $dossier->ordonnances->where('statut', 'delivree')->count() }} délivrée(s)</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 p-4">
                                <p class="text-xs font-bold uppercase text-slate-500">Examens</p>
                                <p class="mt-1 font-semibold text-slate-900">{{ $dossier->examens->count() }} · {{ $dossier->examens->where('statut', 'publiee')->count() }} résultat(s)</p>
                            </div>
                        </div>
                        @if($dossier->compte_rendu)
                            <div class="mt-4 rounded-xl border border-slate-100 p-4 text-sm text-slate-700 whitespace-pre-line">{{ $dossier->compte_rendu }}</div>
                        @endif
                    </x-card>
                @endif
            </div>

            <div class="space-y-6">
                {{-- Pass --}}
                <x-card title="Mon code d'accès" subtitle="À présenter au secrétariat" accent="accent">
                    <div class="text-center">
                        <canvas x-data="qr('{{ $dossier->code_acces }}')" class="mx-auto rounded-xl border border-slate-100"></canvas>
                        <p class="mt-4 font-mono text-2xl font-extrabold tracking-widest text-slate-900">{{ $dossier->code_acces }}</p>
                        <p class="mt-1 text-xs text-slate-500">PIN de vérification : <span class="font-mono font-bold text-slate-800">{{ $dossier->pin }}</span></p>
                        <a href="{{ route('patient.dossiers.pass', $dossier) }}" class="mt-4 inline-block rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Afficher / imprimer le pass</a>
                    </div>
                </x-card>

                {{-- Prise en charge --}}
                <x-card title="Ma prise en charge">
                    <dl class="space-y-3 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Bloc</dt><dd class="font-semibold text-right">{{ $dossier->bloc?->nom ?? 'En attente' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Médecin</dt><dd class="font-semibold text-right">{{ $dossier->medecin ? 'Dr '.$dossier->medecin->name : '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Gravité évaluée</dt><dd>@if($dossier->gravite())<x-badge :color="$dossier->gravite()->color()">{{ $dossier->gravite()->label() }}</x-badge>@else —@endif</dd></div>
                        @if($dossier->facture)
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">Facture</dt><dd class="text-right"><x-badge :color="$dossier->facture->statutColor()">{{ $dossier->facture->statutLabel() }}</x-badge></dd></div>
                        @endif
                    </dl>
                </x-card>

                @if($notifications->isNotEmpty())
                    <x-card title="Notifications" :padding="false">
                        <ul class="divide-y divide-slate-100">
                            @foreach($notifications as $n)
                                <li class="px-5 py-3">
                                    <p class="text-sm font-semibold text-slate-800">{{ $n->data['titre'] }}</p>
                                    <p class="text-xs text-slate-500">{{ $n->data['message'] }}</p>
                                    <p class="mt-1 text-[11px] text-slate-400">{{ $n->created_at->diffForHumans() }}</p>
                                </li>
                            @endforeach
                        </ul>
                        <div class="border-t border-slate-100 px-5 py-2 text-right"><a href="{{ route('notifications.index') }}" class="text-xs font-semibold text-brand-600 hover:underline">Tout voir</a></div>
                    </x-card>
                @endif
            </div>
        </div>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <div class="rounded-2xl border border-slate-200 bg-gradient-to-br from-brand-50 to-white p-8 shadow-card">
                    <p class="text-xs font-bold uppercase tracking-widest text-brand-600">Aucun dossier en cours</p>
                    <h3 class="mt-2 text-2xl font-extrabold text-slate-900">Préparez votre venue à l'hôpital</h3>
                    <p class="mt-2 max-w-xl text-sm text-slate-600">Décrivez vos symptômes au clavier ou à la voix. Vous recevrez immédiatement un code d'accès unique : au secrétariat, votre dossier s'ouvre en quelques secondes et notre moteur de triage prépare votre orientation vers le bloc adapté.</p>
                    <a href="{{ route('patient.symptomes.create') }}" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-5 py-3 text-sm font-bold text-white shadow hover:opacity-95">Déclarer mes symptômes</a>
                </div>
            </div>
            <x-card title="Mon profil">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Téléphone</dt><dd class="font-medium">{{ $user->telephone ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Âge</dt><dd class="font-medium">{{ $user->age() !== null ? $user->age().' ans' : '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Assurance</dt><dd class="font-medium">{{ $user->assuranceResume() ?? 'Aucune' }}</dd></div>
                </dl>
                <a href="{{ route('patient.profil.edit') }}" class="mt-4 inline-block text-xs font-semibold text-brand-600 hover:underline">Modifier mon profil médical</a>
            </x-card>
        </div>
    @endif

    @if($historique->isNotEmpty())
        <x-card title="Mes dossiers précédents" class="mt-6" :padding="false">
            <x-slot:actions><a href="{{ route('patient.dossiers.index') }}" class="text-xs font-semibold text-brand-600 hover:underline">Tout l'historique</a></x-slot:actions>
            <ul class="divide-y divide-slate-100">
                @foreach($historique as $h)
                    <li class="flex items-center justify-between gap-4 px-5 py-3 text-sm">
                        <div>
                            <a href="{{ route('patient.dossiers.show', $h) }}" class="font-semibold text-slate-800 hover:text-brand-600">{{ $h->code_acces }}</a>
                            <span class="text-slate-500"> · {{ $h->created_at->format('d/m/Y') }}@if($h->bloc) · {{ $h->bloc->nom }}@endif @if($h->medecin) · Dr {{ $h->medecin->name }}@endif</span>
                        </div>
                        <x-badge :color="$h->statut->color()">{{ $h->statut->label() }}</x-badge>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif
</x-app-layout>
