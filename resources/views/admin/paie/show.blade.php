<x-app-layout :title="'Paie '.$periode->libelle()" :header="'Paie '.$periode->deMois().' — validation du directeur'">
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $enValidation = $periode->statut === 'soumise';
        $dateModifiable = in_array($periode->statut, ['soumise', 'validee'], true);
        $lignes = $periode->bulletins->mapWithKeys(fn ($b) => [$b->id => [
            'base' => (float) $b->salaire_base, 'unitaire' => (float) $b->prime_garde_unitaire, 'avances' => (float) $b->avances,
            'gardes' => (int) old('lignes.'.$b->id.'.gardes', $b->jours_garde),
            'prime' => (float) old('lignes.'.$b->id.'.prime', $b->prime), 'retenue' => (float) old('lignes.'.$b->id.'.retenue', $b->retenue),
        ]]);
    @endphp
    <x-page-header :title="'Paie '.$periode->deMois()" :subtitle="'Générée le '.($periode->generee_at?->format('d/m/Y à H:i') ?? '—').' par '.($periode->generePar?->name ?? '—').($periode->soumise_at ? ' · soumise le '.$periode->soumise_at->format('d/m/Y à H:i') : '').($periode->validee_at ? ' · validée le '.$periode->validee_at->format('d/m/Y à H:i').' par '.($periode->valideePar?->name ?? '') : '')">
        <x-badge :color="$periode->statutColor()" size="md" dot>{{ $periode->statutLabel() }}</x-badge>
        <a href="{{ route('admin.paie.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Toutes les paies</a>
    </x-page-header>

    @php $minimumGarde = (int) config('gesthos.garde_heures_minimum', 0); @endphp
    <div class="mb-4 rounded-2xl border {{ $minimumGarde > 0 ? 'border-cyan-200 bg-cyan-50 text-cyan-900' : 'border-amber-300 bg-amber-50 text-amber-900' }} px-4 py-3 text-sm">
        @if($minimumGarde > 0)
            <strong>Gardes payées :</strong> une journée compte comme garde si l'employé a pointé au moins <strong>{{ $minimumGarde }} h</strong>. Le nombre de gardes payées est proposé automatiquement ; vous pouvez l'ajuster pour chaque employé avant de valider.
        @else
            <strong>Aucun minimum d'heures de garde n'est défini :</strong> toute journée pointée compte comme une garde payée.
        @endif
        <a href="{{ route('admin.reglages.index', ['onglet' => 'parametres']) }}" class="ml-1 font-semibold underline">{{ $minimumGarde > 0 ? 'Modifier le minimum' : 'Définir le minimum' }}</a>
    </div>

    @if($periode->statut === 'brouillon')
        <div class="mb-6 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">Cette paie est en préparation chez le comptable : elle vous sera transmise pour validation.@if($periode->commentaire) Votre dernier commentaire : « {{ $periode->commentaire }} »@endif</div>
    @endif

    <form method="POST" action="{{ route('admin.paie.update', $periode) }}"
          x-data="{
              lignes: @js($lignes),
              dateTous: '{{ now()->endOfMonth()->format('Y-m-d') }}',
              garde(id) { const l = this.lignes[id]; return Math.round((parseInt(l.gardes) || 0) * l.unitaire); },
              net(id) { const l = this.lignes[id]; return l.base + this.garde(id) + (parseFloat(l.prime) || 0) - (parseFloat(l.retenue) || 0) - l.avances; },
              get total() { return Object.keys(this.lignes).reduce((s, id) => s + this.net(id), 0); },
              appliquerDate() { this.$root.querySelectorAll('input[data-date]:not([disabled])').forEach(i => { i.value = this.dateTous; }); },
              fmt(n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(Math.round(n)); }
          }">
        @csrf @method('PATCH')

        <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-stat label="Employés" :value="$periode->bulletins->count()" color="brand" />
            <div class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
                <span class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></span>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Net total à payer</p>
                <p class="mt-2 text-3xl font-extrabold tracking-tight text-slate-900 tabular-nums"><span x-text="fmt(total)">{{ $fmt($periode->bulletins->sum('net_a_payer')) }}</span> <span class="text-base text-slate-500">{{ $devise }}</span></p>
            </div>
            <x-stat label="Primes de garde" :value="$fmt($periode->bulletins->sum('prime_garde')).' '.$devise" color="cyan" :hint="$periode->bulletins->sum('jours_garde').' garde(s) payée(s) sur '.$periode->bulletins->sum('gardes_pointees').' journée(s) pointée(s)'" />
            <x-stat label="Avances défalquées" :value="$fmt($periode->bulletins->sum('avances')).' '.$devise" color="violet" />
        </div>

        @if($dateModifiable)
            <div class="mb-4 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-card">
                <div>
                    <label class="text-xs font-bold text-slate-600">Date de disponibilité des salaires</label>
                    <input type="date" x-model="dateTous" class="mt-1 block rounded-lg border-slate-300 text-sm">
                </div>
                <button type="button" @click="appliquerDate()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50">Appliquer à tous les employés</button>
                <p class="text-xs text-slate-500">Ou choisissez une date différente pour chaque employé dans le tableau. Le comptable ne pourra annoncer un salaire qu'à partir de sa date.</p>
            </div>
        @endif

        <x-card :padding="false">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Employé</th>
                            <th class="px-3 py-3 text-right">Salaire de base</th>
                            <th class="px-3 py-3 text-right">Gardes &amp; prime de garde</th>
                            <th class="px-3 py-3">Prime (+)</th>
                            <th class="px-3 py-3">Retenue (−)</th>
                            <th class="px-3 py-3 text-right">Avances (−)</th>
                            <th class="px-3 py-3 text-right">Net à payer</th>
                            <th class="px-3 py-3">Salaire prêt le</th>
                            <th class="px-3 py-3">Statut</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($periode->bulletins as $b)
                            @php $verrou = ! $enValidation || $b->estAnnonce(); @endphp
                            <tr class="align-top hover:bg-slate-50/60">
                                <td class="px-4 py-3"><p class="font-semibold text-slate-900">{{ $b->user->name }}</p><p class="text-xs text-slate-500">{{ $b->fonctionLibelle() }}{{ $b->user->bloc ? ' · '.$b->user->bloc->nom : '' }}</p>@if((float) $b->salaire_base <= 0)<x-badge color="amber" size="xs">salaire non fixé</x-badge>@endif</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($b->salaire_base) }}</td>
                                <td class="min-w-[13rem] px-3 py-3 text-right" x-data="{ detail: false }">
                                    <p class="whitespace-nowrap text-[11px] text-slate-500">Pointées : <strong>{{ $b->gardes_pointees }}</strong> · ≥ {{ $minimumGarde }} h : <strong class="{{ $b->gardes_validees < $b->gardes_pointees ? 'text-amber-700' : 'text-emerald-700' }}">{{ $b->gardes_validees }}</strong></p>
                                    <p class="whitespace-nowrap text-[11px] text-slate-400">{{ rtrim(rtrim(number_format((float) $b->heures_garde, 1, ',', ' '), '0'), ',') ?: '0' }} h pointées</p>
                                    @if($verrou || (float) $b->prime_garde_unitaire <= 0)
                                        <p class="whitespace-nowrap tabular-nums">{{ $fmt($b->prime_garde) }}</p><span class="block text-[11px] text-slate-400">{{ $b->jours_garde }} garde(s) payée(s) × {{ $fmt($b->prime_garde_unitaire) }}</span>
                                    @else
                                        <div class="mt-1 flex items-center justify-end gap-1">
                                            <input type="number" name="lignes[{{ $b->id }}][gardes]" x-model.number="lignes[{{ $b->id }}].gardes" min="0" max="{{ max($b->gardes_pointees, $b->jours_garde) }}" step="1" class="w-16 rounded-lg border-slate-300 text-right text-sm tabular-nums" title="Gardes payées">
                                            <span class="text-[11px] text-slate-500">× {{ $fmt($b->prime_garde_unitaire) }}</span>
                                        </div>
                                        <p class="mt-1 whitespace-nowrap font-semibold tabular-nums" x-text="fmt(garde({{ $b->id }}))">{{ $fmt($b->prime_garde) }}</p>
                                        @if($b->gardes_ajustees)<span class="block text-[11px] text-indigo-600">ajusté par vous</span>@endif
                                    @endif
                                    @if(! empty($b->detail_gardes['jours']))
                                        <button type="button" @click="detail = ! detail" class="mt-1 text-[11px] font-semibold text-brand-600 hover:underline" x-text="detail ? 'Masquer le détail' : 'Détail des gardes'"></button>
                                        <ul x-show="detail" x-cloak class="mt-1 space-y-0.5 text-left text-[11px]">
                                            @foreach($b->detail_gardes['jours'] as $j)
                                                <li class="{{ $j['valide'] ? 'text-emerald-700' : 'text-slate-400 line-through' }}">{{ \Illuminate\Support\Carbon::parse($j['date'])->translatedFormat('D d/m') }} : {{ intdiv($j['minutes'], 60) }}h{{ str_pad((string) ($j['minutes'] % 60), 2, '0', STR_PAD_LEFT) }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    @if($verrou)
                                        <span class="tabular-nums">{{ $fmt($b->prime) }}</span>@if($b->prime_motif)<span class="block text-[11px] text-slate-400">{{ $b->prime_motif }}</span>@endif
                                    @else
                                        <input type="number" name="lignes[{{ $b->id }}][prime]" x-model.number="lignes[{{ $b->id }}].prime" min="0" step="1" class="w-28 rounded-lg border-slate-300 text-right text-sm tabular-nums">
                                        <input name="lignes[{{ $b->id }}][prime_motif]" value="{{ old('lignes.'.$b->id.'.prime_motif', $b->prime_motif) }}" placeholder="motif" class="mt-1 block w-28 rounded-lg border-slate-200 text-xs">
                                    @endif
                                </td>
                                <td class="px-3 py-3">
                                    @if($verrou)
                                        <span class="tabular-nums">{{ $fmt($b->retenue) }}</span>@if($b->retenue_motif)<span class="block text-[11px] text-slate-400">{{ $b->retenue_motif }}</span>@endif
                                    @else
                                        <input type="number" name="lignes[{{ $b->id }}][retenue]" x-model.number="lignes[{{ $b->id }}].retenue" min="0" step="1" class="w-28 rounded-lg border-slate-300 text-right text-sm tabular-nums">
                                        <input name="lignes[{{ $b->id }}][retenue_motif]" value="{{ old('lignes.'.$b->id.'.retenue_motif', $b->retenue_motif) }}" placeholder="motif" class="mt-1 block w-28 rounded-lg border-slate-200 text-xs">
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($b->avances) }}@foreach($b->avancesRetenues as $a)<span class="block text-[11px] text-slate-400">{{ $a->numero }}</span>@endforeach</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-extrabold tabular-nums" :class="net({{ $b->id }}) < 0 ? 'text-rose-600' : 'text-slate-900'"><span x-text="fmt(net({{ $b->id }}))">{{ $fmt($b->net_a_payer) }}</span></td>
                                <td class="px-3 py-3">
                                    @if($dateModifiable && ! $b->estAnnonce())
                                        <input type="date" data-date name="lignes[{{ $b->id }}][date_disponibilite]" value="{{ old('lignes.'.$b->id.'.date_disponibilite', $b->date_disponibilite?->format('Y-m-d')) }}" class="w-36 rounded-lg border-slate-300 text-sm">
                                    @else
                                        <span class="text-sm">{{ $b->date_disponibilite?->format('d/m/Y') ?? '—' }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3"><x-badge :color="$b->statutColor()" size="xs">{{ $b->statutLabel() }}</x-badge>@if($b->annonce_at)<span class="block text-[11px] text-slate-400">{{ $b->annonce_at->format('d/m H:i') }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($dateModifiable)
                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 px-5 py-4">
                    @if($enValidation)
                        <p class="mr-auto text-xs text-slate-500">Les avances accordées sont défalquées automatiquement. Le net doit rester positif.</p>
                        <button name="action" value="enregistrer" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Enregistrer</button>
                        <button name="action" value="valider" onclick="return confirm('Valider définitivement les salaires {{ $periode->deMois() }} ? Les montants ne seront plus modifiables.')" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Valider la paie</button>
                    @else
                        <p class="mr-auto text-xs text-slate-500">Paie validée : vous pouvez encore modifier la date des salaires non annoncés.</p>
                        <button name="action" value="enregistrer" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-800">Enregistrer les dates</button>
                    @endif
                </div>
            @endif
        </x-card>
    </form>

    @if($enValidation)
        <x-card title="Renvoyer au comptable" subtitle="En cas d'erreur (employé manquant, grille à corriger…), renvoyez la paie avec un commentaire." class="mt-6">
            <form method="POST" action="{{ route('admin.paie.renvoyer', $periode) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <input name="commentaire" required minlength="3" placeholder="Ce qu'il faut corriger" class="min-w-64 flex-1 rounded-lg border-slate-300 text-sm">
                <button class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-bold text-amber-800 hover:bg-amber-100">Renvoyer pour correction</button>
            </form>
        </x-card>
    @endif
</x-app-layout>
