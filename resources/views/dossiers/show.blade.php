@php
    use App\Enums\StatutDossier;
    $p = $dossier->patient;
    $statut = $dossier->statut;
    $estMedecinTraitant = $mode === 'medecin' && ($dossier->medecin_id === auth()->id() || auth()->user()->isSuperAdmin());
    $peutAgirMedecin = $estMedecinTraitant && $statut !== StatutDossier::Clos;
    $devise = config('gesthos.devise');
@endphp
<x-app-layout :title="'Dossier '.$dossier->code_acces" :header="'Dossier '.$dossier->code_acces.' — '.$p->name">
    <x-page-header :title="$p->name" :subtitle="$dossier->code_acces.' · '.($p->age() !== null ? $p->age().' ans · ' : '').($p->sexe === 'M' ? 'Homme' : ($p->sexe === 'F' ? 'Femme' : 'Sexe non renseigné')).($p->telephone ? ' · '.$p->telephone : '').' · Admission '.(['en_ligne' => 'en ligne', 'direct' => 'directe', 'urgence' => 'urgence'][$dossier->mode_admission] ?? $dossier->mode_admission)">
        @if($dossier->gravite())<x-badge :color="$dossier->gravite()->color()" size="md" dot>{{ $dossier->gravite()->label() }}</x-badge>@endif
        <x-badge :color="$statut->color()" size="md" dot>{{ $statut->label() }}</x-badge>
        @if($mode === 'secretariat')<a href="{{ route('secretariat.dossiers.imprimer', $dossier) }}" target="_blank" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Imprimer la fiche</a>@endif
        @if($mode === 'medecin' && $estMedecinTraitant && $dossier->statutMedicalFinal())<a href="{{ route('medecin.dossiers.imprimer', $dossier) }}" target="_blank" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Dossier de sortie · signer</a>@endif
    </x-page-header>

    @if(! empty($alertes))
        <div class="mb-6 rounded-2xl border border-rose-300 bg-rose-50 p-4">
            <p class="text-sm font-bold text-rose-800">⚠ Contrôle de sécurité médicamenteuse</p>
            <ul class="mt-1 list-disc pl-5 text-sm text-rose-700">@foreach($alertes as $a)<li>{{ $a }}</li>@endforeach</ul>
        </div>
    @endif

    @if($peutAgirMedecin)
        {{-- Brouillons : la saisie non enregistrée d'une carte survit à l'enregistrement d'une autre carte (voir resources/js/app.js) --}}
        <div data-brouillons="gesthos.brouillon.{{ auth()->id() }}.{{ $dossier->id }}." data-erreurs="{{ $errors->any() ? 1 : 0 }}" data-succes="{{ session('success') ? 1 : 0 }}" hidden></div>
        <div data-brouillon-notice style="display: none" class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
            <svg class="h-5 w-5 shrink-0 text-sky-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10"/></svg>
            <p class="flex-1">Saisie non enregistrée conservée dans : <b data-brouillon-liste></b>. Pensez à l'enregistrer.</p>
            <button type="button" data-brouillon-effacer class="rounded-lg border border-sky-300 bg-white px-3 py-1.5 text-xs font-semibold text-sky-800 hover:bg-sky-100">Effacer cette saisie</button>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        {{-- ============ COLONNE PRINCIPALE ============ --}}
        <div class="space-y-6 xl:col-span-2">

            {{-- Actions secrétariat --}}
            @if($mode === 'secretariat')
                @php $ticket = session('ticket_acces'); @endphp
                @if($ticket && ($ticket['dossier_id'] ?? null) === $dossier->id)
                    <div class="rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-5">
                        <p class="text-sm font-bold text-emerald-900">Remettez au patient son code d'accès et son PIN — affichés une seule fois</p>
                        <p class="mt-1 text-xs text-emerald-800">Ils seront exigés au secrétariat pour rouvrir ce dossier (orientation, sortie, remise du dossier).</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-3">
                            <div class="rounded-xl bg-white p-3"><p class="text-xs font-bold uppercase text-slate-500">Patient</p><p class="font-semibold">{{ $ticket['patient'] }}</p></div>
                            <div class="rounded-xl bg-white p-3"><p class="text-xs font-bold uppercase text-slate-500">Code d'accès</p><p class="font-mono text-lg font-extrabold tracking-widest">{{ $ticket['code'] }}</p></div>
                            <div class="rounded-xl bg-white p-3"><p class="text-xs font-bold uppercase text-slate-500">PIN</p><p class="font-mono text-lg font-extrabold tracking-[0.3em]">{{ $ticket['pin'] }}</p></div>
                        </div>
                        <a href="{{ route('secretariat.dossiers.ticket', $dossier) }}" target="_blank" class="mt-3 inline-flex rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">Imprimer le ticket (QR code + PIN)</a>
                    </div>
                @endif

                @if($statut === StatutDossier::PreEnregistre)
                    <x-card title="Étape 1 — Confirmer l'arrivée du patient" subtitle="Code d'accès ou PIN vérifié. Renseignez l'accompagnant éventuel puis ouvrez le dossier." accent="brand">
                        <form method="POST" action="{{ route('secretariat.dossiers.admettre', $dossier) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            <div class="flex-1 min-w-48"><label class="text-xs font-bold text-slate-600">Accompagnant</label><input name="accompagnant" autocomplete="off" class="mt-1 block w-full rounded-lg border-slate-300 text-sm" placeholder="Nom / lien / téléphone"></div>
                            <button class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-700">Ouvrir le dossier</button>
                        </form>
                    </x-card>
                @endif

                @if(in_array($statut, [StatutDossier::Admis, StatutDossier::Oriente], true) && isset($analyse))
                    <x-card title="Étape 2 — Orientation assistée" subtitle="Le moteur de triage analyse les symptômes et la disponibilité réelle des blocs. Validez ou ajustez." accent="violet">
                        @php $graviteRetenue = $dossier->gravite(); @endphp
                        @if($graviteRetenue && $analyse['gravite']->weight() > $graviteRetenue->weight())
                            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                                <strong>Attention :</strong> le moteur de triage estime une gravité plus élevée ({{ $analyse['gravite']->label() }}) que celle choisie à l'accueil ({{ $graviteRetenue->label() }}). Vérifiez avant de valider.
                            </div>
                        @endif
                        <div class="grid gap-4 md:grid-cols-3">
                            <div class="rounded-xl bg-slate-50 p-4">
                                <p class="text-xs font-bold uppercase text-slate-500">Gravité retenue</p>
                                <div class="mt-2">@if($graviteRetenue)<x-badge :color="$graviteRetenue->color()" size="md" dot>{{ $graviteRetenue->label() }}</x-badge>@else<span class="text-sm text-slate-400">Non renseignée</span>@endif</div>
                                <p class="mt-1 text-[11px] text-slate-500">{{ $dossier->gravite_retenue ? 'Choisie par le secrétariat' : ($dossier->gravite_declaree ? 'Déclarée par le patient' : 'Estimation IA') }}</p>
                                <p class="mt-3 text-xs font-bold uppercase text-slate-500">Estimation IA</p>
                                <div class="mt-1 flex items-end gap-2"><span class="text-2xl font-extrabold text-slate-900">{{ $analyse['score'] }}</span><span class="pb-1 text-xs text-slate-500">/100</span></div>
                                <div class="mt-1 h-2 rounded-full bg-slate-200"><div class="h-2 rounded-full bg-gradient-to-r from-emerald-400 via-amber-400 to-red-500" style="width: {{ $analyse['score'] }}%"></div></div>
                                <div class="mt-2"><x-badge :color="$analyse['gravite']->color()" size="xs" dot>{{ $analyse['gravite']->label() }}</x-badge></div>
                            </div>
                            <div class="rounded-xl bg-violet-50 p-4 md:col-span-2">
                                <p class="text-xs font-bold uppercase text-violet-700">Bloc suggéré</p>
                                <p class="mt-1 text-xl font-extrabold text-slate-900">{{ $analyse['bloc']?->nom ?? 'Aucun bloc actif' }}</p>
                                <p class="mt-2 text-xs text-slate-600">{{ $analyse['justification'] }}</p>
                                @if($analyse['termes'])<div class="mt-2 flex flex-wrap gap-1">@foreach($analyse['termes'] as $t)<span class="rounded bg-white px-2 py-0.5 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200">{{ $t }}</span>@endforeach</div>@endif
                            </div>
                        </div>
                        <div class="mt-4 overflow-x-auto">
                            <table class="min-w-full text-xs">
                                <thead class="text-left text-slate-500"><tr><th class="py-1 pr-4">Bloc</th><th class="py-1 pr-4">Pertinence</th><th class="py-1 pr-4">Occupation</th><th class="py-1">Médecins en garde</th></tr></thead>
                                <tbody>@foreach(array_slice($analyse['scores_blocs'], 0, 5) as $sb)<tr class="border-t border-slate-100"><td class="py-1.5 pr-4 font-semibold">{{ $sb['bloc'] }}</td><td class="py-1.5 pr-4">{{ $sb['score'] }}</td><td class="py-1.5 pr-4">{{ $sb['occupation'] }}%</td><td class="py-1.5">{{ $sb['medecins'] }}</td></tr>@endforeach</tbody>
                            </table>
                        </div>
                        <form method="POST" action="{{ route('secretariat.dossiers.orienter', $dossier) }}" class="mt-5 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4">
                            @csrf
                            <div class="flex-1 min-w-56">
                                <label class="text-xs font-bold text-slate-600">Bloc de destination</label>
                                <select name="bloc_id" class="mt-1 block w-full rounded-lg border-slate-300 text-sm" required>
                                    @foreach($blocs as $b)<option value="{{ $b->id }}" @selected(($dossier->bloc_id ?? $analyse['bloc']?->id) === $b->id)>{{ $b->nom }} — {{ $b->tauxOccupation() }}% occupé, {{ $b->medecinsActifs() }} méd. en garde</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label class="text-xs font-bold text-slate-600">Gravité retenue</label>
                                <select name="gravite" class="mt-1 block rounded-lg border-slate-300 text-sm">
                                    @foreach(\App\Enums\Gravite::cases() as $g)<option value="{{ $g->value }}" @selected(($graviteRetenue ?? $analyse['gravite']) === $g)>{{ $g->label() }}{{ $analyse['gravite'] === $g ? ' (estimation IA)' : '' }}</option>@endforeach
                                </select>
                            </div>
                            <button class="rounded-xl bg-violet-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-violet-700">{{ $statut === StatutDossier::Oriente ? 'Réorienter' : 'Valider et notifier le bloc' }}</button>
                        </form>
                    </x-card>
                @endif

                @if($dossier->peutEtreRemis() && $dossier->estRemis())
                    {{-- Guéri en suivi déjà remis : le dossier reste actif pour les rendez-vous, rien d'autre à faire ici --}}
                    <x-card title="Dossier de sortie remis" accent="emerald">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg></span>
                            <p class="min-w-0 flex-1 text-sm text-slate-700">Remis au patient le <strong>{{ $dossier->remis_at->format('d/m/Y à H:i') }}</strong>@if($dossier->remisPar) par {{ $dossier->remisPar->name }}@endif.
                                Le dossier reste actif pour le suivi @if($dossier->prochain_rdv) — prochain rendez-vous le <strong>{{ $dossier->prochain_rdv->format('d/m/Y à H:i') }}</strong>@endif.</p>
                            <a href="{{ route('secretariat.dossiers.imprimer', $dossier) }}" target="_blank" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Réimprimer le dossier de sortie</a>
                        </div>
                    </x-card>
                @elseif($dossier->peutEtreRemis())
                    <x-card title="Étape 3 — Sortie et remise du dossier" subtitle="Le médecin a qualifié le statut. Remettez au patient son compte-rendu, son ordonnance et son prochain rendez-vous." accent="emerald">
                        @php $situationSortie = app(\App\Services\FacturationService::class)->situationDossier($dossier); @endphp
                        @if($situationSortie['bloque'])
                            <div class="mb-4 rounded-2xl border-2 border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                                <p class="font-extrabold">Remise impossible : facturation non soldée</p>
                                @foreach($situationSortie['impayees'] as $fi)
                                    <p class="mt-1">Facture <span class="font-mono font-bold">{{ $fi->numero }}</span> — {{ $fi->statutLabel() }} : payé {{ number_format((float) $fi->montant_paye, 0, ',', ' ') }} sur {{ number_format((float) $fi->reste_a_charge, 0, ',', ' ') }}, <strong>reste {{ number_format($fi->resteDu(), 0, ',', ' ') }} {{ config('gesthos.devise') }}</strong></p>
                                @endforeach
                                @if($situationSortie['non_factures'] !== [])
                                    <p class="mt-1">Actes pas encore facturés : {{ collect($situationSortie['non_factures'])->map(fn ($l) => $l['libelle'].' × '.$l['quantite'])->implode(', ') }}.</p>
                                @endif
                                <p class="mt-2 text-xs">Orientez le patient vers la caisse. Le dossier pourra être remis dès que tout sera facturé et soldé.</p>
                            </div>
                        @endif
                        @error('facturation')<p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap items-center gap-3">
                            <a href="{{ route('secretariat.dossiers.imprimer', $dossier) }}" target="_blank" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Imprimer le dossier de sortie</a>
                            <form method="POST" action="{{ route('secretariat.dossiers.remettre', $dossier) }}">@csrf
                                <button @disabled($situationSortie['bloque']) class="rounded-xl px-5 py-2.5 text-sm font-bold text-white {{ $situationSortie['bloque'] ? 'cursor-not-allowed bg-slate-400' : 'bg-emerald-600 hover:bg-emerald-700' }}">{{ $statut === StatutDossier::GueriSuivi ? 'Remettre (dossier reste actif, suivi)' : 'Remettre et clore le dossier' }}</button>
                            </form>
                        </div>
                    </x-card>
                @endif
            @endif

            {{-- Actions médecin --}}
            @if($mode === 'medecin' && $statut === StatutDossier::Oriente)
                <x-card accent="brand">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div><p class="font-bold text-slate-900">Patient en attente dans {{ $dossier->bloc?->nom ?? 'votre bloc' }}</p><p class="text-sm text-slate-500">Attente : {{ $dossier->dureeAttente() }}</p></div>
                        <form method="POST" action="{{ route('medecin.dossiers.prendre', $dossier) }}">@csrf<button class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-700">Prendre en charge</button></form>
                    </div>
                </x-card>
            @endif

            {{-- Rendez-vous de suivi --}}
            @php
                $rdvs = $dossier->rendezVous->where('statut', '!=', 'annule')->values();
                $rdvCourant = $rdvs->whereIn('statut', ['prevu', 'manque'])->sortByDesc(fn ($r) => [$r->date_prevue->timestamp, $r->id])->first();
                $actionRdv = $mode === 'medecin' && $peutAgirMedecin;
            @endphp
            @if($rdvs->isNotEmpty())
                <x-card title="Rendez-vous de suivi" subtitle="Chaque rendez-vous honoré ouvre une consultation de suivi dans ce même dossier." :accent="$rdvCourant && $rdvCourant->statut === 'manque' ? 'red' : 'brand'" id="rendez-vous">
                    @error('rendez_vous')<p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">{{ $message }}</p>@enderror
                    @if($rdvCourant)
                        <div class="mb-4 rounded-xl border {{ $rdvCourant->statut === 'manque' ? 'border-red-200 bg-red-50' : 'border-brand-100 bg-brand-50/50' }} p-4">
                            <p class="text-sm font-bold text-slate-900">{{ $rdvCourant->rangLibelle() }} : {{ $rdvCourant->date_prevue->translatedFormat('l d F Y à H:i') }}
                                <x-badge :color="$rdvCourant->statutColor()" size="xs">{{ $rdvCourant->statutLabel() }}</x-badge></p>
                            @if($rdvCourant->reprogrammation > 0)<p class="mt-1 text-xs text-slate-500">Reprogrammation {{ $rdvCourant->reprogrammation }}/{{ \App\Models\RendezVous::REPROGRAMMATIONS_MAX }}{{ $rdvCourant->communique_at ? ' · patient prévenu '.($rdvCourant->communique_mode === 'appli' ? 'via l\'appli' : 'par téléphone').' le '.$rdvCourant->communique_at->format('d/m à H:i') : ' · le secrétariat doit prévenir le patient' }}</p>@endif
                            @if($actionRdv)
                                <div class="mt-3 flex flex-wrap items-end gap-3">
                                    @if($rdvCourant->peutEtreHonore())
                                        <form method="POST" action="{{ route('medecin.dossiers.rdv.honorer', [$dossier, $rdvCourant]) }}">@csrf
                                            <button class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Patient présent — ouvrir la consultation du rendez-vous</button></form>
                                    @endif
                                    @if($rdvCourant->peutEtreReprogramme())
                                        <form method="POST" action="{{ route('medecin.dossiers.rdv.reprogrammer', [$dossier, $rdvCourant]) }}" class="flex flex-wrap items-end gap-2">@csrf
                                            <div><label class="text-[11px] font-bold text-slate-600">Nouveau rendez-vous ({{ $rdvCourant->reprogrammation + 1 }}/{{ \App\Models\RendezVous::REPROGRAMMATIONS_MAX }})</label>
                                                <input type="datetime-local" name="date" required min="{{ now()->format('Y-m-d\TH:i') }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></div>
                                            <button class="rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-bold text-white hover:bg-amber-600">Reprogrammer et prévenir le secrétariat</button>
                                        </form>
                                    @elseif($rdvCourant->suiviArrete())
                                        <div class="w-full rounded-lg bg-red-100 px-3 py-2 text-sm text-red-900"><strong>3 rendez-vous manqués :</strong> le suivi s'arrête. Vous pouvez clore le dossier (patient perdu de vue).</div>
                                        <form method="POST" action="{{ route('medecin.dossiers.clore-suivi', $dossier) }}" onsubmit="return confirm('Clore le dossier ? Le patient est considéré comme perdu de vue.')">@csrf
                                            <button class="rounded-xl bg-red-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-red-700">Clore le dossier</button></form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                    <ol class="space-y-2 text-sm">
                        @foreach($rdvs->sortByDesc(fn ($r) => [$r->date_prevue->timestamp, $r->id]) as $r)
                            <li class="flex flex-wrap items-center gap-2">
                                <span class="w-36 shrink-0 tabular-nums text-slate-600">{{ $r->date_prevue->format('d/m/Y à H:i') }}</span>
                                <span class="text-slate-700">{{ $r->rangLibelle() }}</span>
                                <x-badge :color="$r->statutColor()" size="xs">{{ $r->statutLabel() }}</x-badge>
                                @if($r->honore_at)<span class="text-xs text-emerald-700">consultation ouverte le {{ $r->honore_at->format('d/m à H:i') }}</span>@endif
                            </li>
                        @endforeach
                    </ol>
                </x-card>
            @endif

            {{-- Symptômes + motif --}}
            <x-card title="Symptômes déclarés" :subtitle="$dossier->motif_admission ? 'Motif d\'admission : '.$dossier->motif_admission : null">
                <ul class="divide-y divide-slate-100">
                    @foreach($dossier->symptomes as $s)
                        <li class="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0">
                            <div><p class="text-sm text-slate-800">{{ $s->description }}</p><p class="mt-1 text-xs text-slate-400">{{ $s->created_at->format('d/m/Y H:i') }}@if($s->date_apparition) · apparition {{ $s->date_apparition->format('d/m/Y') }}@endif · source : {{ $s->source }}</p></div>
                            <x-badge :color="$s->gravite->color()">{{ $s->gravite->label() }}</x-badge>
                        </li>
                    @endforeach
                </ul>
                @if($p->allergies || $p->antecedents)
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 text-sm">
                        @if($p->allergies)<div class="rounded-xl border border-rose-200 bg-rose-50 p-3"><p class="text-xs font-bold uppercase text-rose-700">Allergies</p><p class="mt-1 text-rose-900">{{ $p->allergies }}</p></div>@endif
                        @if($p->antecedents)<div class="rounded-xl border border-slate-200 bg-slate-50 p-3"><p class="text-xs font-bold uppercase text-slate-500">Antécédents</p><p class="mt-1 text-slate-800">{{ $p->antecedents }}</p></div>@endif
                    </div>
                @endif
            </x-card>

            {{-- Observations médicales --}}
            @if($mode === 'medecin' && $peutAgirMedecin && $statut !== StatutDossier::Oriente)
                @php
                    $obsListe = $dossier->observationsMedicales;
                    $obsJson = $obsListe->map(fn ($o) => ['id' => $o->id, 'jour' => $o->date_observation->format('Y-m-d'), 'date' => $o->date_observation->format('Y-m-d\TH:i'),
                        'libelle' => $o->date_observation->format('d/m/Y à H:i'), 'observations' => $o->observations, 'diagnostic' => $o->diagnostic,
                        'code_cim' => $o->code_cim, 'libelle_cim' => $o->libelle_cim, 'auteur' => $o->medecin_id === auth()->id() || auth()->user()->isSuperAdmin()])->values();
                @endphp
                <x-card title="Observations & diagnostic" subtitle="Chaque consultation ajoute une observation datée : choisissez la date dans le calendrier. Dictée vocale disponible." accent="emerald">
                    <form method="POST" action="{{ route('medecin.dossiers.observations', $dossier) }}" class="space-y-4" data-brouillon="observations" data-brouillon-nom="Observations & diagnostic"
                          x-data="observationsDatees({ entrees: @js($obsJson), date: @js(old('date_observation', now()->format('Y-m-d\TH:i'))), edition: @js(old('observation_id')) })">
                        @csrf @method('PATCH')
                        <input type="hidden" name="observation_id" :value="edition ?? ''">
                        <div class="grid gap-4 md:grid-cols-5">
                            {{-- Petit calendrier : jours ayant une observation marqués d'un point ; un clic choisit la date --}}
                            <div class="rounded-xl border border-slate-200 p-3 md:col-span-2">
                                <div class="flex items-center justify-between">
                                    <button type="button" @click="moisPrecedent()" class="rounded px-2 text-slate-500 hover:bg-slate-100" aria-label="Mois précédent">‹</button>
                                    <p class="text-xs font-bold capitalize text-slate-700" x-text="titreMois()"></p>
                                    <button type="button" @click="moisSuivant()" class="rounded px-2 text-slate-500 hover:bg-slate-100" aria-label="Mois suivant">›</button>
                                </div>
                                <div class="mt-2 grid grid-cols-7 gap-0.5 text-center text-[10px] font-bold text-slate-400"><span>L</span><span>M</span><span>M</span><span>J</span><span>V</span><span>S</span><span>D</span></div>
                                <div class="mt-1 grid grid-cols-7 gap-0.5 text-center text-xs">
                                    <template x-for="(c, i) in cases()" :key="i">
                                        <button type="button" @click="c.jour && choisirJour(c.jour)" :disabled="! c.jour"
                                                class="relative h-7 rounded-md tabular-nums"
                                                :class="! c.jour ? '' : (c.jour === jourChoisi() ? 'bg-emerald-600 font-bold text-white' : (c.aujourdhui ? 'bg-slate-100 font-bold text-slate-900 hover:bg-emerald-50' : 'text-slate-700 hover:bg-emerald-50'))">
                                            <span x-text="c.n"></span>
                                            <span x-show="c.obs" class="absolute bottom-0.5 left-1/2 h-1 w-1 -translate-x-1/2 rounded-full" :class="c.jour === jourChoisi() ? 'bg-white' : 'bg-emerald-500'"></span>
                                        </button>
                                    </template>
                                </div>
                                <p class="mt-2 text-[10px] text-slate-400"><span class="inline-block h-1.5 w-1.5 rounded-full bg-emerald-500 align-middle"></span> jour avec observation</p>
                            </div>
                            <div class="space-y-2 md:col-span-3">
                                <label class="text-xs font-bold text-slate-600">Date et heure de l'observation</label>
                                <input type="datetime-local" name="date_observation" x-model="date" max="{{ now()->addDay()->format('Y-m-d\TH:i') }}" class="block w-full rounded-lg border-slate-300 text-sm">
                                <p x-show="! edition" class="text-xs text-slate-500">Nouvelle observation : elle s'ajoute au suivi chronologique, les précédentes sont conservées.</p>
                                <p x-show="edition" x-cloak class="rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">Correction de l'observation du <span x-text="libelleEdition()"></span>. <button type="button" @click="nouvelle()" class="underline">Revenir à une nouvelle observation</button></p>
                                <template x-if="entreesDuJour().length">
                                    <div class="rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
                                        <p class="font-bold">Ce jour-là :</p>
                                        <template x-for="e in entreesDuJour()" :key="e.id"><p class="mt-1"><span class="font-semibold" x-text="e.libelle.split(' à ')[1]"></span> — <span x-text="(e.diagnostic || e.observations || '').slice(0, 90)"></span></p></template>
                                    </div>
                                </template>
                            </div>
                        </div>
                        <div>
                            <div class="flex items-center justify-between"><label class="text-xs font-bold text-slate-600">Observations cliniques</label><x-dictee target="#observations" /></div>
                            <textarea id="observations" name="observations" rows="5" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Examen clinique, évolution depuis la dernière consultation…">{{ old('observations') }}</textarea>
                        </div>
                        <div>
                            <div class="flex items-center justify-between"><label class="text-xs font-bold text-slate-600">Diagnostic</label><x-dictee target="#diagnostic" /></div>
                            <textarea id="diagnostic" name="diagnostic" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('diagnostic') }}</textarea>
                        </div>
                        {{-- Codification CIM-11 : recherche par mot dans le référentiel, remplissage automatique du code et du libellé --}}
                        <div x-data="{
                                q: '', resultats: [], ouvert: false, chargement: false, timer: null,
                                code: @js(old('code_cim')), libelle: @js(old('libelle_cim')),
                                chercher() {
                                    clearTimeout(this.timer);
                                    if (this.q.trim().length < 2) { this.resultats = []; this.ouvert = false; return; }
                                    this.timer = setTimeout(async () => {
                                        this.chargement = true;
                                        try {
                                            const r = await fetch(@js(route('cim.recherche')) + '?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } });
                                            this.resultats = r.ok ? await r.json() : [];
                                        } catch (e) { this.resultats = []; }
                                        this.chargement = false; this.ouvert = true;
                                    }, 220);
                                },
                                choisir(r) { this.code = r.code; this.libelle = r.libelle; this.q = ''; this.resultats = []; this.ouvert = false; },
                                effacer() { this.code = ''; this.libelle = ''; }
                             }" @cim-charger.window="code = $event.detail.code || ''; libelle = $event.detail.libelle || ''" class="rounded-xl border border-indigo-100 bg-indigo-50/40 p-3">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold text-slate-600">Codification CIM-11 <span class="font-normal text-slate-400">(recherche par mot : « palu », « fracture », « hta »…)</span></label>
                                <button type="button" x-show="code" @click="effacer()" class="text-[11px] text-rose-600 hover:underline">Effacer</button>
                            </div>
                            <div class="relative mt-1">
                                <input x-model="q" @input="chercher()" @focus="ouvert = resultats.length > 0" @keydown.escape="ouvert = false" @click.away="ouvert = false" autocomplete="off"
                                       class="w-full rounded-lg border-slate-300 text-sm pr-8" placeholder="Rechercher une pathologie ou un code…">
                                <span x-show="chargement" class="absolute right-2 top-2.5 h-4 w-4 animate-spin rounded-full border-2 border-indigo-300 border-t-indigo-600"></span>
                                <ul x-show="ouvert" x-cloak class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg">
                                    <template x-for="r in resultats" :key="r.code">
                                        <li @click="choisir(r)" class="flex cursor-pointer items-start gap-3 px-3 py-2 text-sm hover:bg-indigo-50">
                                            <span class="mt-0.5 rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[11px] font-bold text-indigo-700" x-text="r.code"></span>
                                            <span class="flex-1"><span class="text-slate-800" x-text="r.libelle"></span><span class="block text-[11px] text-slate-400" x-text="r.chapitre"></span></span>
                                        </li>
                                    </template>
                                    <li x-show="resultats.length === 0" class="px-3 py-2 text-xs text-slate-500">Aucun résultat : vous pouvez saisir le code et le libellé manuellement ci-dessous.</li>
                                </ul>
                            </div>
                            <div class="mt-2 grid gap-3 sm:grid-cols-3">
                                <div><label class="text-[11px] font-bold text-slate-500">Code retenu</label><input name="code_cim" x-model="code" class="mt-1 w-full rounded-lg border-slate-300 font-mono text-sm" placeholder="ex. 1F40"></div>
                                <div class="sm:col-span-2"><label class="text-[11px] font-bold text-slate-500">Libellé</label><input name="libelle_cim" x-model="libelle" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="ex. Paludisme à Plasmodium falciparum"></div>
                            </div>
                        </div>
                        <div class="text-right"><button class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700" x-text="edition ? 'Enregistrer la correction' : 'Enregistrer l\'observation'">Enregistrer l'observation</button></div>

                        @include('dossiers.partials.observations-chronologie', ['observations' => $obsListe, 'modifiable' => true])
                    </form>
                </x-card>
            @elseif($dossier->observationsMedicales->isNotEmpty() || $dossier->observations || $dossier->diagnostic)
                <x-card title="Observations & diagnostic" subtitle="Suivi chronologique">
                    @if($dossier->observationsMedicales->isNotEmpty())
                        @include('dossiers.partials.observations-chronologie', ['observations' => $dossier->observationsMedicales, 'modifiable' => false])
                    @else
                    @if($dossier->observations)<p class="text-sm text-slate-700 whitespace-pre-line">{{ $dossier->observations }}</p>@endif
                    @if($dossier->diagnostic)<p class="mt-3 text-sm"><span class="font-bold">Diagnostic :</span> {{ $dossier->diagnostic }}@if($dossier->code_cim) <x-badge color="indigo">CIM-11 {{ $dossier->code_cim }}</x-badge> {{ $dossier->libelle_cim }}@endif</p>@endif
                    @endif
                </x-card>
            @endif

            {{-- Prescription --}}
            @if($mode === 'medecin' && $peutAgirMedecin && $statut !== StatutDossier::Oriente && isset($medicaments))
                <x-card title="Prescription" subtitle="L'ordonnance validée est transmise automatiquement à la pharmacie avec l'identité et le code du patient." accent="accent">
                    @php $alertesMed = collect($alertesMedicaments ?? [])->map(fn ($a) => ['m' => $a['message'], 'n' => $a['niveau']]); @endphp
                    @if($p->allergies)
                        <p class="mb-3 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-800"><strong>Allergies déclarées :</strong> {{ $p->allergies }} — les médicaments concernés (même molécule, même famille ou allergie croisée) sont signalés par ⚠.</p>
                    @endif
                    <form method="POST" action="{{ route('medecin.dossiers.ordonnance', $dossier) }}" x-data="{ lignes: [{}], alertes: @js((object) $alertesMed->all()) }" class="space-y-3" data-brouillon="ordonnance" data-brouillon-nom="Prescription">
                        @csrf
                        @if($errors->has('allergie'))
                            <div class="rounded-xl border-2 border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                                <p class="font-extrabold">⚠ Allergie du patient — ordonnance non transmise</p>
                                <ul class="mt-1 list-disc pl-5">@foreach($errors->get('allergie') as $message)<li>{{ $message }}</li>@endforeach</ul>
                                <label class="mt-2 flex items-start gap-2 font-semibold"><input type="checkbox" name="confirmer_allergie" value="1" class="mt-0.5 rounded border-rose-400 text-rose-600">
                                    <span>Je maintiens cette prescription en connaissance de cause (la pharmacie verra l'alerte). Sinon, changez le médicament.</span></label>
                            </div>
                        @endif
                        <template x-for="(l, i) in lignes" :key="i">
                            <div class="grid gap-2 sm:grid-cols-12 items-end">
                                <div class="sm:col-span-5"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Médicament</label>
                                    <select :name="`lignes[${i}][medicament_stock_id]`" x-model="l.med" class="mt-1 w-full rounded-lg border-slate-300 text-sm" required>
                                        <option value="">Choisir…</option>
                                        @foreach($medicaments as $m)<option value="{{ $m->id }}" @disabled($m->qte_stock_centrale <= 0)>{{ isset($alertesMed[$m->id]) ? '⚠ ' : '' }}{{ $m->libelle() }} — stock {{ $m->qte_stock_centrale }}{{ $m->qte_stock_centrale <= 0 ? ' (rupture)' : '' }}{{ isset($alertesMed[$m->id]) ? ' — allergie' : '' }}</option>@endforeach
                                    </select>
                                    <p x-show="alertes[l.med]" x-cloak x-text="alertes[l.med]?.m" class="mt-1 rounded-md px-2 py-1 text-[11px] font-semibold" :class="alertes[l.med]?.n === 'danger' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'"></p></div>
                                <div class="sm:col-span-2"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Qté</label><input type="number" min="1" :name="`lignes[${i}][quantite]`" class="mt-1 w-full rounded-lg border-slate-300 text-sm" required></div>
                                <div class="sm:col-span-3"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Posologie</label><input :name="`lignes[${i}][posologie]`" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="1 cp × 3/j"></div>
                                <div class="sm:col-span-1"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Durée</label><input :name="`lignes[${i}][duree]`" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="5 j"></div>
                                <div class="sm:col-span-1 text-right"><button type="button" @click="lignes.splice(i,1)" x-show="lignes.length > 1" class="text-xs text-rose-500 hover:underline">Retirer</button></div>
                            </div>
                        </template>
                        <div class="flex items-center justify-between">
                            <button type="button" @click="lignes.push({})" class="text-xs font-semibold text-brand-600 hover:underline">+ Ajouter une ligne</button>
                        </div>
                        <div><div class="flex items-center justify-between"><label class="text-xs font-bold text-slate-600">Notes pour la pharmacie / le patient</label><x-dictee target="#notes-ord" /></div><textarea id="notes-ord" name="notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></textarea></div>
                        <div class="text-right"><button class="rounded-xl bg-accent-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-accent-700">Valider l'ordonnance → Pharmacie</button></div>
                    </form>
                </x-card>

                <x-card title="Demande d'examen" subtitle="Transmise au laboratoire ou à l'imagerie avec l'identité et le code du patient." accent="amber">
                    <form method="POST" action="{{ route('medecin.dossiers.examen', $dossier) }}" class="grid gap-3 sm:grid-cols-12 items-end" x-data="{ type: 'laboratoire' }" data-brouillon="examen" data-brouillon-nom="Demande d'examen">
                        @csrf
                        <div class="sm:col-span-3"><label class="text-[11px] font-bold text-slate-500">Type</label><select name="type" x-model="type" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="laboratoire">Laboratoire</option><option value="radiologie">Imagerie / Radio</option></select></div>
                        <div class="sm:col-span-5"><label class="text-[11px] font-bold text-slate-500">Examen</label>
                            <input name="libelle" list="cat-labo" x-show="type === 'laboratoire'" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Choisir ou saisir" :required="type === 'laboratoire'" :disabled="type !== 'laboratoire'">
                            <input name="libelle" list="cat-radio" x-show="type === 'radiologie'" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Choisir ou saisir" :required="type === 'radiologie'" :disabled="type !== 'radiologie'">
                            <datalist id="cat-labo">@foreach($catalogue['laboratoire'] as $lib => $prix)<option value="{{ $lib }}">{{ number_format($prix, 0, ',', ' ') }} {{ $devise }}</option>@endforeach</datalist>
                            <datalist id="cat-radio">@foreach($catalogue['radiologie'] as $lib => $prix)<option value="{{ $lib }}">{{ number_format($prix, 0, ',', ' ') }} {{ $devise }}</option>@endforeach</datalist>
                        </div>
                        <div class="sm:col-span-2"><label class="text-[11px] font-bold text-slate-500">Priorité</label><select name="priorite" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="normale">Normale</option><option value="urgente">Urgente</option></select></div>
                        <div class="sm:col-span-2"><button class="w-full rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-bold text-white hover:bg-amber-600">Demander</button></div>
                        <div class="sm:col-span-12"><input name="details" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Renseignements cliniques pour le laboratoire (facultatif)"></div>
                    </form>
                </x-card>

                <x-card title="Qualification du statut patient" subtitle="Obligatoire à chaque acte ou réévaluation. Le compte-rendu est requis pour clore les soins." accent="red">
                    <form method="POST" action="{{ route('medecin.dossiers.statut', $dossier) }}" class="space-y-4" x-data="{ statut: '{{ old('statut', $statut->isMedical() ? $statut->value : 'en_cours') }}' }" data-brouillon="statut" data-brouillon-nom="Qualification du statut">
                        @csrf @method('PATCH')
                        <div class="grid gap-2 sm:grid-cols-4">
                            @foreach([['en_cours', 'En cours de traitement', 'Soins ou examens en cours', 'blue'], ['gueri_suivi', 'Guéri mais en suivi', 'RDV de contrôle ou téléconsultation', 'amber'], ['gueri_libere', 'Guéri / Libéré', 'Sortie définitive, dossier clos', 'emerald'], ['decede', 'Décédé', 'Registre des décès, clôture médico-légale', 'red']] as [$v, $l, $d, $c])
                                <label class="cursor-pointer rounded-xl border-2 p-3 text-xs transition" :class="statut === '{{ $v }}' ? 'border-{{ $c }}-500 bg-{{ $c }}-50' : 'border-slate-200 hover:border-slate-300'">
                                    <input type="radio" name="statut" value="{{ $v }}" x-model="statut" class="sr-only">
                                    <span class="block font-bold text-slate-800">{{ $l }}</span><span class="text-slate-500">{{ $d }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div x-show="statut !== 'en_cours'" class="space-y-3">
                            <div><div class="flex items-center justify-between"><label class="text-xs font-bold text-slate-600">Compte-rendu de sortie *</label><x-dictee target="#compte_rendu" /></div><textarea id="compte_rendu" name="compte_rendu" rows="4" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('compte_rendu', $dossier->compte_rendu) }}</textarea></div>
                            <div><div class="flex items-center justify-between"><label class="text-xs font-bold text-slate-600">Consignes de sortie</label><x-dictee target="#consignes" /></div><textarea id="consignes" name="consignes_sortie" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('consignes_sortie', $dossier->consignes_sortie) }}</textarea></div>
                            <div x-show="statut === 'gueri_suivi'"><label class="text-xs font-bold text-slate-600">Prochain rendez-vous *</label><input type="datetime-local" name="prochain_rdv" value="{{ old('prochain_rdv', $dossier->prochain_rdv && $dossier->prochain_rdv->isFuture() ? $dossier->prochain_rdv->format('Y-m-d\TH:i') : '') }}" class="mt-1 rounded-lg border-slate-300 text-sm"></div>
                        </div>
                        <div class="text-right"><button class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-bold text-white hover:bg-slate-800">Enregistrer le statut</button></div>
                    </form>
                </x-card>
            @endif

            {{-- Ordonnances (lecture) --}}
            @if($dossier->ordonnances->isNotEmpty())
                <x-card title="Ordonnances">
                    @foreach($dossier->ordonnances as $ord)
                        @php
                            $editable = $mode === 'medecin' && $peutAgirMedecin && isset($medicaments) && $ord->estModifiable();
                            $lignesEdition = $ord->lignes->map(fn ($l) => ['id' => $l->id, 'med' => (string) $l->medicament_stock_id, 'qte' => $l->quantite,
                                'pos' => $l->posologie, 'duree' => $l->duree, 'livre' => $l->quantite_delivree, 'nom' => $l->medicament->libelle()])->values();
                            $lignesSaisies = $lignesEdition;
                            if ($editable && (int) old('_ordonnance') === $ord->id && is_array(old('lignes'))) {
                                // Modification refusée (allergie à confirmer, quantité…) : la saisie du médecin est reprise
                                $parId = $ord->lignes->keyBy('id');
                                $lignesSaisies = collect(old('lignes'))->values()->map(fn ($l) => ['id' => filled($l['id'] ?? null) ? (int) $l['id'] : null,
                                    'med' => (string) ($l['medicament_stock_id'] ?? ''), 'qte' => $l['quantite'] ?? 1, 'pos' => $l['posologie'] ?? '', 'duree' => $l['duree'] ?? '',
                                    'livre' => (int) ($parId->get((int) ($l['id'] ?? 0))?->quantite_delivree ?? 0), 'nom' => $parId->get((int) ($l['id'] ?? 0))?->medicament->libelle() ?? '']);
                            }
                        @endphp
                        <div class="mb-3 rounded-xl border border-slate-100 p-4 last:mb-0" x-data="{ edition: {{ $errors->has('ordonnance_'.$ord->id) ? 'true' : 'false' }}, lignes: @js($lignesSaisies) }">
                            <div class="flex flex-wrap items-center justify-between gap-2"><p class="text-sm font-bold">Ordonnance #{{ $ord->id }} · {{ $ord->created_at->format('d/m/Y H:i') }}@if($ord->medecin) · Dr {{ $ord->medecin->name }}@endif</p>
                                <div class="flex items-center gap-2">
                                    <x-badge :color="$ord->statutColor()">{{ $ord->statutLabel() }}</x-badge>
                                    @if($editable)<button type="button" x-show="! edition" @click="edition = true" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-50">Modifier</button>@endif
                                </div>
                            </div>
                            @if($ord->modifiee_at)<p class="mt-1 text-[11px] text-amber-700">{{ $ord->statut === 'annulee' ? 'Annulée' : 'Modifiée' }} le {{ $ord->modifiee_at->format('d/m/Y à H:i') }}@if($ord->modificateur) par Dr {{ $ord->modificateur->name }}@endif</p>@endif
                            @if($ord->allergie_confirmee_at)<p class="mt-1 text-[11px] font-semibold text-rose-700">⚠ Maintenue malgré une alerte d'allergie le {{ $ord->allergie_confirmee_at->format('d/m/Y à H:i') }}@if($ord->allergieConfirmeePar) par Dr {{ $ord->allergieConfirmeePar->name }}@endif</p>@endif
                            <ul class="mt-2 space-y-1 text-sm" x-show="! edition">@foreach($ord->lignes as $l)<li class="flex justify-between"><span>{{ $l->medicament->libelle() }} <span class="text-slate-500">{{ $l->posologie }} {{ $l->duree }}</span></span><span class="tabular-nums">{{ $l->quantite_delivree }}/{{ $l->quantite }}</span></li>@endforeach</ul>
                            @if($ord->notes)<p class="mt-1 text-xs text-slate-500" x-show="! edition">Notes : {{ $ord->notes }}</p>@endif
                            @if($errors->has('ordonnance_'.$ord->id))
                                <div class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">@foreach($errors->get('ordonnance_'.$ord->id) as $message)<p>{{ $message }}</p>@endforeach</div>
                            @endif
                            @if($editable)
                                <form method="POST" action="{{ route('medecin.dossiers.ordonnances.update', [$dossier, $ord]) }}" x-show="edition" x-cloak class="mt-3 space-y-3 rounded-xl bg-slate-50 p-3">
                                    @csrf @method('PUT')
                                    <p class="text-xs text-slate-500">Les quantités déjà délivrées par la pharmacie restent acquises : une ligne délivrée ne peut pas descendre sous ce qui a été remis. La pharmacie est prévenue de chaque modification.</p>
                                    <template x-for="(l, i) in lignes" :key="i">
                                        <div class="grid items-end gap-2 sm:grid-cols-12">
                                            <input type="hidden" :name="`lignes[${i}][id]`" :value="l.id ?? ''">
                                            <div class="sm:col-span-5"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Médicament</label>
                                                <template x-if="l.livre > 0"><div class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"><span x-text="l.nom"></span> <span class="text-[11px] text-emerald-700" x-text="`· ${l.livre} délivré(s)`"></span><input type="hidden" :name="`lignes[${i}][medicament_stock_id]`" :value="l.med"></div></template>
                                                <template x-if="! l.livre">
                                                    <select :name="`lignes[${i}][medicament_stock_id]`" x-model="l.med" class="mt-1 w-full rounded-lg border-slate-300 text-sm" required>
                                                        <option value="">Choisir…</option>
                                                        @foreach($medicaments as $m)<option value="{{ $m->id }}">{{ isset($alertesMedicaments[$m->id]) ? '⚠ ' : '' }}{{ $m->libelle() }} — stock {{ $m->qte_stock_centrale }}{{ $m->qte_stock_centrale <= 0 ? ' (rupture)' : '' }}{{ isset($alertesMedicaments[$m->id]) ? ' — allergie' : '' }}</option>@endforeach
                                                    </select>
                                                </template></div>
                                            <div class="sm:col-span-2"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Qté</label><input type="number" :min="Math.max(1, l.livre || 0)" :name="`lignes[${i}][quantite]`" x-model="l.qte" class="mt-1 w-full rounded-lg border-slate-300 text-sm" required></div>
                                            <div class="sm:col-span-3"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Posologie</label><input :name="`lignes[${i}][posologie]`" x-model="l.pos" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="1 cp × 3/j"></div>
                                            <div class="sm:col-span-1"><label class="text-[11px] font-bold text-slate-500" x-show="i === 0">Durée</label><input :name="`lignes[${i}][duree]`" x-model="l.duree" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="5 j"></div>
                                            <div class="sm:col-span-1 text-right"><button type="button" @click="lignes.splice(i, 1)" x-show="! l.livre && lignes.length > 1" class="text-xs text-rose-500 hover:underline">Retirer</button></div>
                                        </div>
                                    </template>
                                    <button type="button" @click="lignes.push({ id: null, med: '', qte: 1, pos: '', duree: '', livre: 0, nom: '' })" class="text-xs font-semibold text-brand-600 hover:underline">+ Ajouter une ligne</button>
                                    <input type="hidden" name="_ordonnance" value="{{ $ord->id }}">
                                    <div><label class="text-xs font-bold text-slate-600">Notes pour la pharmacie / le patient</label><textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ (int) old('_ordonnance') === $ord->id ? old('notes') : $ord->notes }}</textarea></div>
                                    @if($errors->has('allergie_'.$ord->id))
                                        <label class="flex items-start gap-2 rounded-lg border border-rose-300 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-900"><input type="checkbox" name="confirmer_allergie" value="1" class="mt-0.5 rounded border-rose-400 text-rose-600">
                                            <span>Je maintiens cette modification malgré l'allergie signalée ci-dessus (la pharmacie verra l'alerte).</span></label>
                                    @endif
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        <button type="button" @click="edition = false; lignes = @js($lignesEdition)" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Abandonner</button>
                                        <button class="rounded-xl bg-accent-600 px-4 py-2 text-sm font-bold text-white hover:bg-accent-700">Enregistrer les modifications → Pharmacie</button>
                                    </div>
                                </form>
                                @if($ord->estAnnulable())
                                    <form method="POST" action="{{ route('medecin.dossiers.ordonnances.annuler', [$dossier, $ord]) }}" x-show="edition" x-cloak class="mt-2 text-right" onsubmit="return confirm('Annuler cette ordonnance ? La pharmacie ne la délivrera pas.')">
                                        @csrf<button class="text-xs font-semibold text-rose-600 hover:underline">Annuler toute l'ordonnance</button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    @endforeach
                </x-card>
            @endif

            {{-- Examens (lecture) --}}
            @if($dossier->examens->isNotEmpty())
                <x-card title="Examens">
                    @foreach($dossier->examens as $ex)
                        <div class="mb-3 rounded-xl border border-slate-100 p-4 last:mb-0">
                            <div class="flex items-center justify-between"><p class="text-sm font-bold">{{ $ex->libelle }} <span class="font-normal text-slate-500">· {{ $ex->typeLabel() }}</span>@if($ex->estUrgente()) <x-badge color="red" size="xs">Urgent</x-badge>@endif</p><x-badge :color="$ex->statutColor()">{{ $ex->statutLabel() }}</x-badge></div>
                            @if($ex->resultat)<p class="mt-2 text-sm text-slate-700 whitespace-pre-line">{{ $ex->resultat }}</p>@endif
                            @if($ex->interpretation)<p class="mt-1 text-xs text-slate-500"><strong>Interprétation :</strong> {{ $ex->interpretation }}</p>@endif
                            @if($ex->fichier_path)<a href="{{ Storage::url($ex->fichier_path) }}" target="_blank" class="text-xs font-semibold text-brand-600 hover:underline">Document joint</a>@endif
                            <p class="mt-1 text-[11px] text-slate-400">Demandé le {{ $ex->created_at->format('d/m H:i') }}@if($ex->publiee_at) · publié le {{ $ex->publiee_at->format('d/m H:i') }} par {{ $ex->laborantin?->name }}@endif</p>
                        </div>
                    @endforeach
                </x-card>
            @endif

            @if($dossier->compte_rendu && $mode !== 'medecin')
                <x-card title="Compte-rendu de sortie" accent="emerald">
                    <p class="text-sm text-slate-700 whitespace-pre-line">{{ $dossier->compte_rendu }}</p>
                    @if($dossier->consignes_sortie)<p class="mt-3 text-sm"><span class="font-bold">Consignes :</span> {{ $dossier->consignes_sortie }}</p>@endif
                    @if($dossier->prochain_rdv)<p class="mt-2 text-sm"><span class="font-bold">Prochain RDV :</span> {{ $dossier->prochain_rdv->format('d/m/Y à H:i') }}</p>@endif
                </x-card>
            @endif
        </div>

        {{-- ============ COLONNE LATÉRALE ============ --}}
        <div class="space-y-6">
            <x-card title="Prise en charge">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Bloc</dt><dd class="font-semibold text-right">{{ $dossier->bloc?->nom ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Médecin traitant</dt><dd class="font-semibold text-right">{{ $dossier->medecin ? 'Dr '.$dossier->medecin->name : '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Secrétaire</dt><dd class="text-right">{{ $dossier->secretaire?->name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Bloc suggéré (IA)</dt><dd class="text-right">{{ $dossier->blocSuggere?->nom ?? '—' }}@if($dossier->score_ia !== null) <span class="text-xs text-slate-400">({{ $dossier->score_ia }}/100)</span>@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Admis</dt><dd class="text-right">{{ $dossier->admitted_at?->format('d/m H:i') ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Orienté</dt><dd class="text-right">{{ $dossier->oriented_at?->format('d/m H:i') ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Pris en charge</dt><dd class="text-right">{{ $dossier->taken_at?->format('d/m H:i') ?? '—' }}</dd></div>
                    @if($dossier->lit)<div class="flex justify-between gap-3"><dt class="text-slate-500">Lit</dt><dd class="text-right font-semibold">{{ $dossier->lit->numero }}</dd></div>@endif
                    @if($dossier->hospitalisations->isNotEmpty())
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Hospitalisation</dt>
                            <dd class="text-right text-xs">@foreach($dossier->hospitalisations as $h)<span class="block">Lit {{ $h->lit_numero }} · {{ $h->debut_at->format('d/m H:i') }} → {{ $h->fin_at?->format('d/m H:i') ?? 'en cours' }} · <strong>{{ $h->nuits() }} nuitée(s)</strong></span>@endforeach</dd>
                        </div>
                    @endif
                    @if($dossier->accompagnant)<div class="flex justify-between gap-3"><dt class="text-slate-500">Accompagnant</dt><dd class="text-right">{{ $dossier->accompagnant }}</dd></div>@endif
                    @if($p->assurance_nom)<div class="flex justify-between gap-3"><dt class="text-slate-500">Assurance</dt><dd class="text-right">{{ $p->assuranceResume() }}</dd></div>@endif
                    @if($p->groupe_sanguin)<div class="flex justify-between gap-3"><dt class="text-slate-500">Groupe sanguin</dt><dd class="text-right font-semibold">{{ $p->groupe_sanguin }}</dd></div>@endif
                </dl>
                @if($mode === 'medecin' && $peutAgirMedecin && $statut === StatutDossier::EnCours)
                    <div class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                        @if(isset($litsLibres) && $litsLibres->isNotEmpty() && ! $dossier->lit)
                            <form method="POST" action="{{ route('medecin.dossiers.lit', $dossier) }}" class="flex gap-2">@csrf
                                <select name="lit_id" class="min-w-0 flex-1 rounded-lg border-slate-300 text-xs" title="Lit et tarif par nuitée">@foreach($litsLibres as $lit)<option value="{{ $lit->id }}">Lit {{ $lit->numero }}{{ $lit->chambre ? ' · ch. '.$lit->chambre : '' }} · {{ $lit->categorieAppliquee()?->nom ?? 'Standard' }} ({{ number_format($lit->tarifNuitee(), 0, ',', ' ') }} {{ $devise }}/nuit)</option>@endforeach</select>
                                <button class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-bold text-white">Hospitaliser</button>
                            </form>
                        @endif
                        @if(isset($confreres) && $confreres->isNotEmpty())
                            <form method="POST" action="{{ route('medecin.dossiers.transferer', $dossier) }}" class="space-y-2" x-data="{ open: false }" data-brouillon="transfert" data-brouillon-nom="Transfert à un confrère" data-brouillon-ouvrir="open">@csrf
                                <button type="button" @click="open = !open" class="text-xs font-semibold text-slate-600 hover:text-slate-900">Relève / transférer à un confrère ▾</button>
                                <div x-show="open" x-cloak class="space-y-2">
                                    <select name="medecin_id" class="w-full rounded-lg border-slate-300 text-xs">@foreach($confreres as $c)<option value="{{ $c->id }}">Dr {{ $c->name }}{{ $c->bloc ? ' — '.$c->bloc->nom : '' }}</option>@endforeach</select>
                                    <input name="motif" class="w-full rounded-lg border-slate-300 text-xs" placeholder="Motif (fin de garde, avis spécialisé…)">
                                    <button class="w-full rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-bold text-white">Transférer avec résumé automatique</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endif
            </x-card>

            {{-- Constantes vitales --}}
            <x-card title="Constantes vitales" subtitle="Carnet de soins">
                @if($mode === 'medecin' && $peutAgirMedecin && $statut !== StatutDossier::Oriente)
                    <form method="POST" action="{{ route('medecin.dossiers.constantes', $dossier) }}" class="mb-4 grid grid-cols-2 gap-2 text-xs" data-brouillon="constantes" data-brouillon-nom="Constantes vitales">@csrf
                        <input name="tension_systolique" type="number" placeholder="TA sys." class="rounded-lg border-slate-300 text-xs">
                        <input name="tension_diastolique" type="number" placeholder="TA dia." class="rounded-lg border-slate-300 text-xs">
                        <input name="temperature" type="number" step="0.1" placeholder="T° (°C)" class="rounded-lg border-slate-300 text-xs">
                        <input name="pouls" type="number" placeholder="Pouls (bpm)" class="rounded-lg border-slate-300 text-xs">
                        <input name="glycemie" type="number" step="0.01" placeholder="Glycémie" class="rounded-lg border-slate-300 text-xs">
                        <input name="saturation" type="number" placeholder="SpO₂ (%)" class="rounded-lg border-slate-300 text-xs">
                        <input name="poids" type="number" step="0.1" placeholder="Poids (kg)" class="rounded-lg border-slate-300 text-xs">
                        <button class="rounded-lg bg-slate-800 px-3 py-2 font-bold text-white">Relever</button>
                    </form>
                @endif
                @forelse($dossier->constantes as $c)
                    <div class="border-t border-slate-100 py-2 text-xs first:border-0">
                        <p class="text-slate-400">{{ $c->created_at->format('d/m H:i') }} · {{ $c->auteur?->name }}</p>
                        <p class="mt-0.5 flex flex-wrap gap-x-3 font-medium text-slate-800">
                            @if($c->tension())<span>TA {{ $c->tension() }}</span>@endif
                            @if($c->temperature)<span>{{ $c->temperature }} °C</span>@endif
                            @if($c->pouls)<span>{{ $c->pouls }} bpm</span>@endif
                            @if($c->glycemie)<span>Gly {{ $c->glycemie }}</span>@endif
                            @if($c->saturation)<span>SpO₂ {{ $c->saturation }}%</span>@endif
                            @if($c->poids)<span>{{ $c->poids }} kg</span>@endif
                        </p>
                        @if($c->note)<p class="text-slate-500">{{ $c->note }}</p>@endif
                    </div>
                @empty
                    <p class="text-xs text-slate-400">Aucune constante relevée.</p>
                @endforelse
            </x-card>

            @if(isset($antecedents) && $antecedents->isNotEmpty())
                <x-card title="Venues précédentes">
                    <ul class="space-y-2 text-xs">@foreach($antecedents as $a)<li class="flex justify-between gap-2"><span>{{ $a->created_at->format('d/m/Y') }} · {{ $a->diagnostic ?: $a->statut->label() }}</span><span class="text-slate-400">{{ $a->medecin ? 'Dr '.$a->medecin->name : '' }}</span></li>@endforeach</ul>
                </x-card>
            @endif

            @if(isset($dossier->facture) && $dossier->facture)
                <x-card title="Facturation">
                    <dl class="space-y-1.5 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">{{ $dossier->facture->numero }}</dt><dd><x-badge :color="$dossier->facture->statutColor()">{{ $dossier->facture->statutLabel() }}</x-badge></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Total</dt><dd class="font-semibold">{{ number_format($dossier->facture->total, 0, ',', ' ') }} {{ $devise }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Assurance</dt><dd class="text-right text-xs">{{ $dossier->facture->assuranceLibelle() }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Payé</dt><dd class="text-emerald-700">{{ number_format($dossier->facture->montant_paye, 0, ',', ' ') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Reste dû</dt><dd class="font-bold">{{ number_format($dossier->facture->resteDu(), 0, ',', ' ') }} {{ $devise }}</dd></div>
                    </dl>
                </x-card>
            @endif

            <x-card title="Journal du dossier" :padding="false">
                <ul class="max-h-[28rem] divide-y divide-slate-100 overflow-y-auto">
                    @foreach($dossier->journal as $j)
                        <li class="flex gap-3 px-5 py-2.5 text-xs">
                            <span class="mt-1 h-2 w-2 flex-shrink-0 rounded-full bg-{{ $j->color() }}-500"></span>
                            <div><p class="text-slate-700">{{ $j->description }}</p><p class="text-slate-400">{{ $j->created_at->format('d/m/Y H:i:s') }}@if($j->user) · {{ $j->user->name }}@endif</p></div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>
    </div>
</x-app-layout>
