<x-app-layout :title="'Facture '.$facture->numero" :header="'Facture '.$facture->numero.' — '.$facture->nomClient()">
    @php
        $devise = config('gesthos.devise');
        $d = $facture->dossier;
        $lectureSeule = $lectureSeule ?? false;
        $assurances = $assurances ?? collect();
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $modifiable = ! $lectureSeule && $facture->statut !== 'annulee';
        $mutuelles = $mutuelles ?? collect();
        $tiersPayant = $tiersPayant ?? null;
        $categories = \App\Models\Mutuelle::CATEGORIES;
        // Colonnes « Assurance » et « Patient » dès qu'une assurance couvre la facture
        $assuree = $facture->assurance_nom || (float) $facture->part_assurance > 0;
        $nbColonnes = $assuree ? 6 : 4;
    @endphp
    <x-page-header :title="'Facture '.$facture->numero" :subtitle="($facture->estComptoir() ? 'Vente au comptoir · ' : '').$facture->nomClient().' · '.$facture->reference().' · émise le '.($facture->emise_at?->format('d/m/Y à H:i') ?? '—').' par '.($facture->emetteur?->name ?? '—')">
        <x-badge :color="$facture->statutColor()" size="md" dot>{{ $facture->statutLabel() }}</x-badge>
        <button onclick="window.print()" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 print:hidden">Imprimer</button>
    </x-page-header>

    @if(! $lectureSeule && $d?->a_facturer_depuis && $facture->statut !== 'annulee')
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl border-2 border-amber-300 bg-amber-50 px-5 py-3 print:hidden">
            <p class="min-w-0 flex-1 text-sm text-amber-900"><span class="font-bold">Nouveaux actes à facturer</span> depuis le {{ $d->a_facturer_depuis->format('d/m/Y à H:i') }} (médicaments délivrés, examen, nuitées…).
                Ils seront ajoutés à cette même facture{{ \App\Services\FacturationService::estVerrouillee($facture) ? ' (ce qui a déjà été payé reste acquis)' : '' }} : mettez-la à jour avant d'encaisser.</p>
            <form method="POST" action="{{ route('caisse.facturer', $d) }}">@csrf<button class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-bold text-white hover:bg-amber-700">Ajouter les nouveaux actes à la facture</button></form>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Détail de la facture" :padding="false" accent="brand">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Acte</th><th class="px-5 py-3 text-right">Qté</th><th class="px-5 py-3 text-right">P.U.</th><th class="px-5 py-3 text-right">Montant</th>@if($assuree)<th class="px-5 py-3 text-right">Assurance</th><th class="px-5 py-3 text-right">Patient</th>@endif</tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @php $lots = $facture->lots(); @endphp
                            @foreach($lots as $cle => $lot)
                                @if($lots->count() > 1)
                                    @php $pl = \App\Services\FacturationService::partsDuLot($lot); @endphp
                                    <tr class="{{ $loop->first ? 'bg-slate-50' : 'bg-amber-50' }}"><td colspan="{{ $nbColonnes }}" class="px-5 py-2 text-xs font-bold {{ $loop->first ? 'text-slate-600' : 'text-amber-800' }}">
                                        {{ $loop->first ? 'Facture initiale' : 'Nouveaux actes' }} — ajoutés le {{ ($lot->first()->ajoutee_at ?? $facture->emise_at)->format('d/m/Y à H:i') }}
                                        <span class="float-right tabular-nums">{{ $loop->first ? '' : '+ ' }}{{ $fmt($pl['montant']) }} {{ $devise }}@if($assuree) · assurance {{ $fmt($pl['assurance']) }} · patient {{ $fmt($pl['patient']) }}@endif</span></td></tr>
                                @endif
                            @foreach($lot as $l)
                                <tr><td class="px-5 py-3"><x-badge color="slate" size="xs">{{ $l->typeLabel() }}</x-badge><span class="mt-0.5 block">{{ $l->libelle }}</span>@if($l->type === 'hospitalisation')<span class="block text-[11px] text-slate-400">{{ $l->quantite }} nuitée(s) × {{ $fmt($l->prix_unitaire) }}</span>@endif</td><td class="px-5 py-3 text-right tabular-nums">{{ $l->quantite }}</td><td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $fmt($l->prix_unitaire) }}</td><td class="whitespace-nowrap px-5 py-3 text-right font-semibold tabular-nums">{{ $fmt($l->montant) }}</td>
                                    @if($assuree)
                                        <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums text-violet-700">
                                            @if($l->taux_assurance === 0 && $l->categorieAssurance() === 'medicament' && $facture->assurance_nom)<span class="text-[11px] font-semibold text-rose-600">non remboursé</span>
                                            @else{{ $fmt($l->part_assurance) }}@if($l->taux_assurance !== null)<span class="block text-[11px] text-slate-400">{{ $l->taux_assurance }} %</span>@endif
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-5 py-3 text-right font-semibold tabular-nums">{{ $fmt($l->partPatient()) }}</td>
                                    @endif
                                </tr>
                            @endforeach
                            @endforeach
                        </tbody>
                        <tfoot class="bg-slate-50 text-sm">
                            <tr><td colspan="{{ $nbColonnes - 1 }}" class="px-5 py-2 text-right font-semibold">Total</td><td class="whitespace-nowrap px-5 py-2 text-right font-bold tabular-nums">{{ $fmt($facture->total) }} {{ $devise }}</td></tr>
                            @unless($facture->estComptoir())
                                <tr><td colspan="{{ $nbColonnes - 1 }}" class="px-5 py-2 text-right text-slate-600">Part assurance — {{ $facture->assuranceLibelle() }}</td><td class="px-5 py-2 text-right tabular-nums text-slate-600">- {{ $fmt($facture->part_assurance) }}</td></tr>
                            @endunless
                            <tr><td colspan="{{ $nbColonnes - 1 }}" class="px-5 py-2 text-right font-bold">{{ $facture->estComptoir() ? 'À payer par le client' : 'Reste à charge patient (ticket modérateur)' }}</td><td class="whitespace-nowrap px-5 py-2 text-right text-lg font-extrabold tabular-nums">{{ $fmt($facture->reste_a_charge) }} {{ $devise }}</td></tr>
                            <tr><td colspan="{{ $nbColonnes - 1 }}" class="px-5 py-2 text-right text-slate-600">Déjà payé</td><td class="px-5 py-2 text-right tabular-nums text-emerald-700">{{ $fmt($facture->montant_paye) }}</td></tr>
                            <tr><td colspan="{{ $nbColonnes - 1 }}" class="px-5 py-2 text-right font-bold text-amber-800">Reste dû</td><td class="whitespace-nowrap px-5 py-2 text-right font-extrabold tabular-nums text-amber-800">{{ $fmt($facture->resteDu()) }} {{ $devise }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </x-card>

            @php $evenements = $facture->evenements; $ajouts = $evenements->where('type', 'ajout')->filter(fn ($e) => ! empty($e->details['avant'])); @endphp
            @if($evenements->isNotEmpty())
                <x-card title="Historique de la facture" :subtitle="$facture->estComptoir() ? 'Tout ce qui a été facturé et payé pour cette vente, dans l\'ordre, horodaté.' : 'Tout ce qui a été facturé et payé pour ce dossier, dans l\'ordre, horodaté.'" :padding="false" accent="indigo">
                    @foreach($ajouts as $e)
                        @php
                            // Situation avant l'ajout, puis part de l'assurance et part du patient sur les seuls nouveaux actes
                            $av = $e->details['avant'];
                            $t0 = (float) $av['total']; $p0 = (float) $av['paye']; $d0 = (float) $av['reste_du'];
                            $a0 = (float) ($av['part_assurance'] ?? max(0, $t0 - $p0 - $d0));
                            $r0 = $t0 - $a0;
                            $a1 = (float) $e->part_assurance_apres;
                            $aLot = max(0, $a1 - $a0);
                            $wPatient = (float) $e->montant - $aLot;
                            $assureLot = $a0 > 0 || $a1 > 0;
                            $m = fn ($n) => '<strong>'.$fmt($n).' '.e($devise).'</strong>';
                        @endphp
                        <div class="space-y-1 border-b border-amber-100 bg-amber-50/70 px-5 py-3 text-sm text-amber-950">
                            <p class="text-xs font-bold uppercase tracking-wide text-amber-700">Nouveaux actes du {{ $e->created_at->format('d/m/Y à H:i') }}</p>
                            @if($assureLot)
                                <p><span class="font-semibold">Avant :</span> la facture était de {!! $m($t0) !!}. L'assurance en prenait {!! $m($a0) !!}, il restait donc {!! $m($r0) !!} à la charge du patient ;
                                    il avait payé {!! $m($p0) !!}{!! $d0 > 0.009 ? ' et il lui restait '.$m($d0).' à régler' : ', il ne lui restait rien à régler' !!}.</p>
                            @else
                                <p><span class="font-semibold">Avant :</span> la facture était de {!! $m($t0) !!} ; le patient avait payé {!! $m($p0) !!}{!! $d0 > 0.009 ? ' et il restait '.$m($d0).' à régler' : ', il ne restait rien à régler' !!}.</p>
                            @endif
                            <p><span class="font-semibold">Nouveaux actes :</span> {!! $m($e->montant) !!}@if(! empty($e->details['lignes'])) ({{ collect($e->details['lignes'])->map(fn ($l) => $l['libelle'].' × '.$l['quantite'])->implode(', ') }})@endif.
                                @if($assureLot) L'assurance en prend {!! $m($aLot) !!} ; le patient doit donc {!! $m($wPatient) !!} pour ces actes.@endif</p>
                            <p><span class="font-semibold">Reste à payer à ce moment :</span> {!! $m($e->reste_du_apres) !!}@if($d0 > 0.009) ({{ $fmt($d0) }} qui restaient + {{ $fmt($wPatient) }} de nouveaux actes)@endif.
                                <span class="text-amber-800/80">Facture au total : {{ $fmt($e->total_apres) }} {{ $devise }}{{ $assureLot ? ', dont '.$fmt($a1)." pour l'assurance et ".$fmt((float) $e->total_apres - $a1).' pour le patient' : '' }} ; déjà payé : {{ $fmt($e->paye_apres) }} {{ $devise }}.</span></p>
                        </div>
                    @endforeach
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-3 py-3">Date</th><th class="px-3 py-3">Opération</th><th class="px-3 py-3 text-right">Montant</th><th class="px-3 py-3 text-right">Total facture</th>@if($assuree)<th class="px-3 py-3 text-right">Assurance</th>@endif<th class="px-3 py-3 text-right">Payé</th><th class="px-3 py-3 text-right">Reste à payer</th></tr></thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($evenements as $e)
                                    <tr>
                                        <td class="whitespace-nowrap px-3 py-3 text-xs text-slate-500">{{ $e->created_at->format('d/m/Y H:i') }}</td>
                                        <td class="px-3 py-3"><x-badge :color="$e->typeColor()" size="xs">{{ $e->typeLabel() }}</x-badge> <span class="text-xs text-slate-600">{{ in_array($e->libelle, [$e->typeLabel(), 'Nouveaux actes ajoutés à la facture'], true) ? '' : $e->libelle.' · ' }}{{ $e->user?->name }}</span></td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums {{ $e->type === 'paiement' ? 'text-emerald-700' : '' }}">{{ $e->type === 'paiement' ? '− ' : ($e->type === 'assurance' ? '' : '+ ') }}{{ $fmt($e->montant) }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($e->total_apres) }}</td>
                                        @if($assuree)<td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-violet-700">{{ $fmt($e->part_assurance_apres) }}</td>@endif
                                        <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums text-emerald-700">{{ $fmt($e->paye_apres) }}</td>
                                        <td class="whitespace-nowrap px-3 py-3 text-right font-bold tabular-nums {{ (float) $e->reste_du_apres > 0 ? 'text-amber-800' : 'text-emerald-700' }}">{{ $fmt($e->reste_du_apres) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-card>
            @endif

            <x-card title="Paiements" :padding="false">
                <ul class="divide-y divide-slate-100">
                    @forelse($facture->paiements as $p)
                        <li class="flex items-center gap-3 px-5 py-3 text-sm"><a href="{{ $lectureSeule ? '#' : route('caisse.recus.show', $p) }}" class="font-mono text-xs hover:text-brand-600">{{ $p->numero_recu }}</a><span class="text-xs text-slate-500">{{ $p->created_at->format('d/m/Y H:i') }}</span><span class="flex-1">{{ $p->modeLabel() }}@if($p->reference) · réf. {{ $p->reference }}@endif · {{ $p->caissier?->name }}</span><span class="font-bold tabular-nums">{{ $fmt($p->montant) }}</span></li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">Aucun paiement enregistré.</li>
                    @endforelse
                </ul>
            </x-card>
        </div>

        <div class="space-y-6">
            {{-- Suivi du paiement du patient : payé / reste / soldé --}}
            <x-card title="Suivi du paiement" :accent="$facture->estSoldee() ? 'emerald' : 'amber'">
                <div class="flex items-center justify-between">
                    <x-badge :color="$facture->statutColor()" size="md" dot>{{ $facture->statutLabel() }}</x-badge>
                    <span class="text-sm font-bold tabular-nums text-slate-700">{{ $facture->pourcentagePaye() }} %</span>
                </div>
                <div class="mt-3 h-2.5 rounded-full bg-slate-100"><div class="h-2.5 rounded-full {{ $facture->estSoldee() ? 'bg-emerald-500' : 'bg-amber-500' }}" style="width: {{ $facture->pourcentagePaye() }}%"></div></div>
                <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-slate-50 p-2"><dt class="text-[11px] font-bold uppercase text-slate-500">À payer</dt><dd class="font-bold tabular-nums">{{ $fmt($facture->reste_a_charge) }}</dd></div>
                    <div class="rounded-xl bg-emerald-50 p-2"><dt class="text-[11px] font-bold uppercase text-emerald-700">Payé</dt><dd class="font-bold tabular-nums text-emerald-800">{{ $fmt($facture->montant_paye) }}</dd></div>
                    <div class="rounded-xl {{ $facture->resteDu() > 0 ? 'bg-amber-50' : 'bg-emerald-50' }} p-2"><dt class="text-[11px] font-bold uppercase {{ $facture->resteDu() > 0 ? 'text-amber-700' : 'text-emerald-700' }}">Reste</dt><dd class="font-bold tabular-nums {{ $facture->resteDu() > 0 ? 'text-amber-800' : 'text-emerald-800' }}">{{ $fmt($facture->resteDu()) }}</dd></div>
                </dl>
                @if($facture->estSoldee() && $facture->payee_at)<p class="mt-3 text-xs text-emerald-700">Soldée le {{ $facture->payee_at->format('d/m/Y à H:i') }}.</p>@endif
            </x-card>

            @if($facture->estComptoir())
                {{-- Vente au comptoir : médicaments sans ordonnance, réglés entièrement par le client --}}
                <x-card title="Vente au comptoir" subtitle="Médicaments vendus sans ordonnance par la pharmacie" accent="emerald">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Vente</dt><dd class="font-mono">{{ $facture->venteComptoir?->numero ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Préparée par</dt><dd class="text-right">{{ $facture->venteComptoir?->pharmacien?->name ?? $facture->emetteur?->name ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Suivi</dt><dd>@if($facture->venteComptoir)<x-badge :color="$facture->venteComptoir->statutColor()" size="xs">{{ $facture->venteComptoir->statutLabel() }}</x-badge>@endif</dd></div>
                    </dl>
                    <p class="mt-3 text-xs text-slate-500">Pas de tiers-payant : le client règle la totalité. Une fois la facture soldée, la pharmacie est prévenue et lui remet ses médicaments.</p>
                </x-card>
            @else
            {{-- Tiers-payant : mutuelle configurée (taux par catégorie) ou assurance saisie librement, ou montant fixe --}}
            <x-card title="Assurance / tiers-payant" :subtitle="$facture->assurance_saisie_at ? 'Saisi le '.$facture->assurance_saisie_at->format('d/m/Y H:i').' par '.($facture->assuranceSaisiePar?->name ?? '—') : 'Repris du profil du patient'" accent="violet">
                @if($modifiable && $tiersPayant)
                    @php
                        $choixInitial = (string) old('assurance_choix', $facture->mutuelle_id ? (string) $facture->mutuelle_id : ($facture->assurance_nom ? 'autre' : ''));
                        $modeInitial = old('assurance_mode', $facture->assurance_mode === 'montant' ? 'montant' : 'categories');
                        $modeInitial = in_array($modeInitial, ['montant', 'categories'], true) ? $modeInitial : 'categories';
                        $tauxInitial = [];
                        foreach (array_keys($categories) as $c) {
                            $tauxInitial[$c] = (int) (old('taux.'.$c) ?? ($facture->assurance_mode === 'categories' ? (($facture->assurance_taux ?? [])[$c] ?? 0) : ($facture->assurance_nom ? $facture->taux_couverture : 0)));
                        }
                        $fixeInitial = (float) old('assurance_valeur', (float) $facture->assurance_montant_fixe);
                    @endphp
                    <form method="POST" action="{{ route('caisse.factures.assurance', $facture) }}" class="space-y-3 print:hidden"
                          x-data="{
                              lignes: @js($tiersPayant['lignes']), nonRemb: @js($tiersPayant['nonRemboursables']), mutuelles: @js((object) $tiersPayant['mutuelles']),
                              categories: @js(array_keys($categories)),
                              choix: @js($choixInitial), nom: @js((string) old('assurance_nom', $facture->mutuelle_id ? '' : $facture->assurance_nom)),
                              mode: @js($modeInitial), taux: @js((object) $tauxInitial), fixe: @js($fixeInitial), memeTaux: '',
                              get assure() { return this.choix !== '' && (this.choix !== 'autre' || (this.nom || '').trim() !== ''); },
                              exclu(l) {
                                  if (l.c !== 'medicament' || ! l.med) return false;
                                  if (this.nonRemb.includes(l.med)) return true;
                                  const m = this.mutuelles[this.choix];
                                  return !! (m && m.exclus.includes(l.med));
                              },
                              parts() {
                                  if (! this.assure) return this.lignes.map(() => 0);
                                  if (this.mode === 'montant') {
                                      let reste = Math.round(parseFloat(this.fixe) || 0);
                                      return this.lignes.map(l => { if (this.exclu(l)) return 0; const p = Math.max(0, Math.min(reste, l.m)); reste -= p; return p; });
                                  }
                                  // Même calcul que la caisse : part arrondie au franc sur chaque lot, répartie sur ses lignes
                                  const exactes = this.lignes.map(l => this.exclu(l) ? 0 : Math.round(l.m * Math.min(100, Math.max(0, parseInt(this.taux[l.c]) || 0)) / 100 * 1e6) / 1e6);
                                  const parts = exactes.map(Math.floor);
                                  const lots = {};
                                  this.lignes.forEach((l, i) => (lots[l.lot] ??= []).push(i));
                                  Object.values(lots).forEach(ind => {
                                      let manque = Math.round(ind.reduce((s, i) => s + exactes[i], 0)) - ind.reduce((s, i) => s + parts[i], 0);
                                      [...ind].sort((a, b) => (exactes[b] - parts[b]) - (exactes[a] - parts[a]) || this.lignes[b].m - this.lignes[a].m)
                                          .forEach(i => { if (manque > 0) { parts[i]++; manque--; } });
                                  });
                                  return parts;
                              },
                              get total() { return this.lignes.reduce((s, l) => s + l.m, 0); },
                              get part() { return this.parts().reduce((s, p) => s + p, 0); },
                              partCategorie(c) { const p = this.parts(); return this.lignes.reduce((s, l, i) => s + (l.c === c ? p[i] : 0), 0); },
                              exclusCategorie(c) { return this.lignes.filter(l => l.c === c && this.exclu(l)).length; },
                              choisir() { const m = this.mutuelles[this.choix]; if (m) { this.taux = { ...m.taux }; this.mode = 'categories'; } },
                              partout() { const t = parseInt(this.memeTaux); if (isNaN(t)) return; this.categories.forEach(c => this.taux[c] = Math.min(100, Math.max(0, t))); },
                              fmt(n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(Math.round(n)); }
                          }">
                        @csrf
                        <div>
                            <x-input-label for="assurance_choix" value="Assurance / mutuelle" />
                            <select id="assurance_choix" name="assurance_choix" x-model="choix" @change="choisir()" class="mt-1 w-full rounded-md border-slate-300 text-sm">
                                <option value="">Aucune assurance (le patient paie tout)</option>
                                @foreach($mutuelles as $mu)<option value="{{ $mu->id }}">{{ $mu->nom }}{{ $mu->actif ? '' : ' (désactivée)' }}</option>@endforeach
                                <option value="autre">Autre assurance (saisie libre)</option>
                            </select>
                            @if($mutuelles->isEmpty())<p class="mt-1 text-[11px] text-slate-500">Aucune mutuelle enregistrée : le Directeur peut les ajouter, avec leurs taux, dans « Tarifs &amp; réglages › Assurances ».</p>@endif
                        </div>
                        <div x-show="choix === 'autre'" x-cloak>
                            <x-input-label for="assurance_nom" value="Nom de l'assurance" />
                            <x-text-input id="assurance_nom" name="assurance_nom" x-model="nom" list="assurances-connues" class="mt-1 w-full" autocomplete="off" placeholder="ex. assurance de l'employeur" />
                            <datalist id="assurances-connues">@foreach($assurances as $a)<option value="{{ $a }}">@endforeach</datalist>
                        </div>
                        <div x-show="assure" x-cloak class="space-y-3">
                            <div><x-input-label for="numero_assurance" value="N° d'assuré / de prise en charge" /><x-text-input id="numero_assurance" name="numero_assurance" class="mt-1 w-full" :value="old('numero_assurance', $facture->numero_assurance)" autocomplete="off" /></div>
                            <div class="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1 text-xs font-bold">
                                <button type="button" @click="mode = 'categories'" class="rounded-md px-2 py-1.5" :class="mode === 'categories' ? 'bg-white shadow text-slate-900' : 'text-slate-500'">Taux par catégorie</button>
                                <button type="button" @click="mode = 'montant'" class="rounded-md px-2 py-1.5" :class="mode === 'montant' ? 'bg-white shadow text-slate-900' : 'text-slate-500'">Montant fixe</button>
                            </div>
                            <div x-show="mode === 'categories'" class="rounded-xl border border-slate-200">
                                <div class="grid grid-cols-12 gap-2 border-b border-slate-100 bg-slate-50 px-3 py-1.5 text-[10px] font-bold uppercase tracking-wide text-slate-500"><span class="col-span-5">Catégorie</span><span class="col-span-4 text-right">Taux</span><span class="col-span-3 text-right">Part</span></div>
                                @foreach($categories as $c => $libelle)
                                    <div class="grid grid-cols-12 items-center gap-2 px-3 py-1.5 text-xs">
                                        <span class="col-span-5 leading-tight">{{ $libelle }}
                                            <span class="block text-[10px] text-slate-400">{{ $tiersPayant['montants'][$c] > 0 ? $fmt($tiersPayant['montants'][$c]).' '.$devise.' sur la facture' : 'rien sur la facture' }}</span>
                                            @if($c === 'medicament')<span x-show="exclusCategorie('medicament') > 0" class="block text-[10px] font-semibold text-rose-600" x-text="exclusCategorie('medicament') + ' non remboursé(s)'"></span>@endif
                                        </span>
                                        <div class="relative col-span-4"><input type="number" name="taux[{{ $c }}]" x-model="taux.{{ $c }}" min="0" max="100" step="1" inputmode="numeric" class="w-full min-w-[4.5rem] rounded-md border-slate-300 py-1 pl-1.5 pr-6 text-right text-sm font-bold tabular-nums [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" aria-label="Taux {{ $libelle }}"><span class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-[11px] font-semibold text-slate-400">%</span></div>
                                        <span class="col-span-3 text-right font-semibold tabular-nums text-violet-800" x-text="fmt(partCategorie('{{ $c }}'))"></span>
                                    </div>
                                @endforeach
                                <div class="flex items-center gap-2 border-t border-slate-100 px-3 py-2 text-[11px] text-slate-500">
                                    Même taux partout :
                                    <input type="number" x-model="memeTaux" min="0" max="100" step="1" inputmode="numeric" class="w-20 rounded-md border-slate-300 py-0.5 text-right text-xs font-bold [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" aria-label="Même taux pour toutes les catégories">
                                    <button type="button" @click="partout()" class="rounded-md border border-slate-200 bg-white px-2 py-0.5 font-semibold text-slate-700 hover:bg-slate-50">Appliquer</button>
                                </div>
                            </div>
                            <div x-show="mode === 'montant'" class="relative">
                                <input type="number" name="assurance_valeur" x-model="fixe" min="0" step="1" class="w-full rounded-lg border-slate-300 pr-16 text-sm font-bold" aria-label="Montant pris en charge">
                                <span class="pointer-events-none absolute right-3 top-2.5 text-xs font-semibold text-slate-500">{{ $devise }}</span>
                                <p class="mt-1 text-[11px] text-slate-500">L'assurance paie au plus ce montant pour la facture (les médicaments non remboursés en sont exclus).</p>
                            </div>
                            <label class="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" name="memoriser" value="1" checked class="rounded border-slate-300 text-violet-600"> Mémoriser sur la fiche du patient</label>
                        </div>
                        <input type="hidden" name="assurance_mode" :value="assure ? mode : 'taux'" value="{{ $modeInitial }}">
                        <dl class="space-y-1 rounded-xl bg-violet-50 p-3 text-sm">
                            <div class="flex justify-between"><dt class="text-slate-600">Part assurance</dt><dd class="font-bold tabular-nums text-violet-800"><span x-text="fmt(part)">{{ $fmt($facture->part_assurance) }}</span> {{ $devise }}</dd></div>
                            <div class="flex justify-between"><dt class="text-slate-600">Reste à charge patient</dt><dd class="font-bold tabular-nums"><span x-text="fmt(total - part)">{{ $fmt($facture->reste_a_charge) }}</span> {{ $devise }}</dd></div>
                        </dl>
                        @if((float) $facture->montant_paye > 0)<p class="text-[11px] text-slate-500">Le patient a déjà payé {{ $fmt($facture->montant_paye) }} {{ $devise }} : son reste à charge ne peut pas descendre en dessous.</p>@endif
                        @error('assurance_valeur')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        @error('taux.*')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        <button class="w-full rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-violet-700">Appliquer le tiers-payant</button>
                    </form>
                @else
                    <p class="text-sm">{{ $facture->assuranceLibelle() }}@if($facture->numero_assurance) · n° {{ $facture->numero_assurance }}@endif</p>
                    <p class="mt-1 text-sm">Part prise en charge : <strong>{{ $fmt($facture->part_assurance) }} {{ $devise }}</strong></p>
                @endif
            </x-card>
            @endif

            @if(! $lectureSeule && ! $facture->estSoldee() && $facture->statut !== 'annulee')
                <x-card title="Encaisser" accent="emerald">
                    @if(! $session)
                        <p class="text-sm text-amber-800">Ouvrez une session de caisse pour encaisser.</p>
                        <a href="{{ route('caisse.dashboard') }}" class="mt-3 inline-block text-sm font-semibold text-brand-600 hover:underline">Aller à ma caisse</a>
                    @else
                        <form method="POST" action="{{ route('caisse.paiements.store', $facture) }}" class="space-y-3">
                            @csrf
                            <div><x-input-label value="Montant *" /><x-text-input name="montant" type="number" step="1" min="1" :value="(int) round($facture->resteDu())" :max="(int) ceil($facture->resteDu())" class="mt-1 w-full text-lg font-bold" required /></div>
                            <div><x-input-label value="Mode de paiement *" /><select name="mode" class="mt-1 w-full rounded-md border-slate-300 text-sm">@foreach(\App\Models\Paiement::MODES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                            <div><x-input-label value="Référence (transaction, chèque…)" /><x-text-input name="reference" class="mt-1 w-full" /></div>
                            <button class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Enregistrer et imprimer le reçu</button>
                        </form>
                    @endif
                </x-card>
            @endif

            @if($facture->estComptoir())
                <x-card title="Client">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Nom</dt><dd class="text-right font-semibold">{{ $facture->nomClient() }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Téléphone</dt><dd class="text-right">{{ $facture->venteComptoir?->client_telephone ?? '—' }}</dd></div>
                    </dl>
                </x-card>
            @else
            <x-card title="Patient">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Nom</dt><dd class="font-semibold">{{ $d->patient->name }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Téléphone</dt><dd>{{ $d->patient->telephone ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Gravité</dt><dd>@if($d->gravite())<x-badge :color="$d->gravite()->color()" size="xs" dot>{{ $d->gravite()->label() }}</x-badge>@else — @endif</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Bloc</dt><dd>{{ $d->bloc?->nom ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Médecin</dt><dd>{{ $d->medecin ? 'Dr '.$d->medecin->name : '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Assurance</dt><dd class="text-right">{{ $facture->assurance_nom ?? 'Aucune' }}@if($facture->numero_assurance) · {{ $facture->numero_assurance }}@endif</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Dossier</dt><dd><x-badge :color="$d->statut->color()" size="xs">{{ $d->statut->label() }}</x-badge></dd></div>
                </dl>
            </x-card>
            @endif
        </div>
    </div>
</x-app-layout>
