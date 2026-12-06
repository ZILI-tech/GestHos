<x-app-layout title="Tarifs & réglages" header="Tarifs & réglages">
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $defaut = $categories->firstWhere('par_defaut', true);
        $champ = 'mt-1 w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    @endphp

    <x-page-header title="Tarifs & réglages" subtitle="Hospitalisation, catalogue des examens, assurances et paramètres de l'établissement. Seul le Directeur peut les modifier ; chaque changement est horodaté et inscrit au journal d'activité." />

    {{-- Onglets --}}
    <nav class="mb-6 flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm font-semibold" aria-label="Onglets">
        @foreach($onglets as $cle => $libelle)
            <a href="{{ route('admin.reglages.index', ['onglet' => $cle]) }}"
               class="{{ $onglet === $cle ? 'bg-white text-slate-900 shadow' : 'text-slate-500 hover:text-slate-800' }} rounded-lg px-4 py-2 transition">
                {{ $libelle }}
                @if($cle === 'hospitalisation')<span class="ml-1 text-xs font-medium text-slate-400">{{ $categories->count() }}</span>@endif
                @if($cle === 'examens')<span class="ml-1 text-xs font-medium text-slate-400">{{ (int) $compteurs->sum('n') }}</span>@endif
                @if($cle === 'assurances')<span class="ml-1 text-xs font-medium text-slate-400">{{ $mutuelles->where('actif', true)->count() }}</span>@endif
            </a>
        @endforeach
    </nav>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">

        {{-- =============================================================== HOSPITALISATION --}}
        @if($onglet === 'hospitalisation')
            <x-card title="Catégories d'hospitalisation" subtitle="Chaque lit suit une catégorie et son tarif par nuitée. Les lits sans catégorie suivent la catégorie par défaut.">
                <div class="divide-y divide-slate-100">
                    @foreach($categories as $c)
                        <div x-data="{ edition: {{ $errors->any() && (int) old('categorie_id') === $c->id ? 'true' : 'false' }} }" class="py-3 first:pt-0" id="categorie-{{ $c->id }}">
                            <div x-show="! edition" class="flex flex-wrap items-center gap-x-4 gap-y-2 {{ $c->actif ? '' : 'opacity-60' }}">
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-center gap-2 font-semibold text-slate-900">
                                        {{ $c->nom }}
                                        @if($c->par_defaut)<x-badge color="indigo" size="xs">Par défaut</x-badge>@endif
                                        @if(! $c->actif)<x-badge color="slate" size="xs">Désactivée</x-badge>@endif
                                    </p>
                                    <p class="text-xs text-slate-500">{{ $c->description ?: '—' }}</p>
                                </div>
                                <div class="w-36 text-right">
                                    <p class="text-lg font-extrabold tabular-nums text-slate-900">{{ $fmt($c->tarif_nuitee) }} <span class="text-xs font-semibold text-slate-500">{{ $devise }}</span></p>
                                    <p class="text-[11px] text-slate-400">par nuitée</p>
                                </div>
                                @php $nbLits = $c->par_defaut ? $c->lits_count + $litsParDefaut : $c->lits_count; @endphp
                                <div class="w-16 text-center" @if($c->par_defaut && $litsParDefaut) title="dont {{ $litsParDefaut }} lit(s) sans catégorie active" @endif><p class="font-bold tabular-nums">{{ $nbLits }}</p><p class="text-[11px] text-slate-400">lit(s)</p></div>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="edition = true" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">Modifier</button>
                                    @unless($c->par_defaut)
                                        <form method="POST" action="{{ route('admin.reglages.categories.destroy', $c) }}" onsubmit="return confirm(@js('Supprimer la catégorie « '.$c->nom.' » ? Ses lits suivront la catégorie par défaut.'))">
                                            @csrf @method('DELETE')
                                            <button class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Supprimer</button>
                                        </form>
                                    @endunless
                                </div>
                            </div>
                            <form x-show="edition" x-cloak method="POST" action="{{ route('admin.reglages.categories.update', $c) }}" class="grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-12">
                                @csrf @method('PATCH')
                                <input type="hidden" name="categorie_id" value="{{ $c->id }}">
                                <div class="sm:col-span-7"><x-input-label value="Nom *" /><x-text-input name="nom" :value="(int) old('categorie_id') === $c->id ? old('nom', $c->nom) : $c->nom" class="mt-1 w-full" required maxlength="100" /></div>
                                <div class="sm:col-span-5"><x-input-label :value="'Tarif par nuitée ('.$devise.') *'" /><x-text-input name="tarif_nuitee" type="number" min="0" step="1" :value="(int) old('categorie_id') === $c->id ? old('tarif_nuitee', (int) $c->tarif_nuitee) : (int) $c->tarif_nuitee" class="mt-1 w-full" required /></div>
                                <div class="sm:col-span-12"><x-input-label value="Description" /><x-text-input name="description" :value="$c->description" class="mt-1 w-full" maxlength="255" /></div>
                                <div class="flex flex-wrap items-center gap-4 text-sm sm:col-span-8">
                                    @if($c->par_defaut)
                                        <p class="text-xs text-slate-500">Catégorie par défaut : toujours active. Pour en changer, cochez « par défaut » sur une autre catégorie.</p>
                                    @else
                                        <label class="flex items-center gap-2"><input type="checkbox" name="par_defaut" value="1" class="rounded border-slate-300 text-indigo-600"> En faire la catégorie par défaut</label>
                                        <label class="flex items-center gap-2"><input type="checkbox" name="actif" value="1" @checked($c->actif) class="rounded border-slate-300 text-indigo-600"> Active</label>
                                    @endif
                                </div>
                                <div class="flex items-center justify-end gap-2 sm:col-span-4">
                                    <button type="button" @click="edition = false" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold">Annuler</button>
                                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white">Enregistrer</button>
                                </div>
                                @if($c->updated_at)<p class="text-[11px] text-slate-400 sm:col-span-12">Modifiée le {{ $c->updated_at->format('d/m/Y à H:i') }}@if($c->auteur) par {{ $c->auteur->name }}@endif</p>@endif
                            </form>
                        </div>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('admin.reglages.categories.store') }}" class="mt-4 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-12 sm:items-end">
                    @csrf
                    <p class="text-sm font-bold text-slate-800 sm:col-span-12">Nouvelle catégorie</p>
                    <div class="sm:col-span-7"><x-input-label value="Nom *" /><x-text-input name="nom" :value="old('categorie_id') ? '' : old('nom')" class="mt-1 w-full" placeholder="ex. Chambre individuelle, VIP, Soins intensifs" required maxlength="100" /></div>
                    <div class="sm:col-span-5"><x-input-label :value="'Tarif par nuitée ('.$devise.') *'" /><x-text-input name="tarif_nuitee" type="number" min="0" step="1" :value="old('categorie_id') ? '' : old('tarif_nuitee')" class="mt-1 w-full" required /></div>
                    <div class="sm:col-span-9"><x-input-label value="Description" /><x-text-input name="description" class="mt-1 w-full" maxlength="255" placeholder="facultatif" /></div>
                    <div class="sm:col-span-3"><button class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Ajouter</button></div>
                    <label class="flex items-center gap-2 text-xs text-slate-600 sm:col-span-12"><input type="checkbox" name="par_defaut" value="1" class="rounded border-slate-300 text-indigo-600"> En faire la catégorie par défaut</label>
                </form>
            </x-card>

            <x-card title="Règle de facturation" subtitle="Comment les nuitées sont comptées.">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="space-y-2 text-sm text-slate-600">
                        <p>Chaque nuit passée dans un lit (chaque passage de minuit) est facturée au tarif de la <b>catégorie du lit au moment de l'entrée</b> du patient.</p>
                        <p>Un changement de tarif ne modifie pas les séjours déjà commencés. Un changement de lit ouvre un nouveau séjour, au tarif du nouveau lit.</p>
                    </div>
                    <form method="POST" action="{{ route('admin.reglages.parametres') }}" class="rounded-xl bg-slate-50 p-4">
                        @csrf @method('PATCH')
                        <input type="hidden" name="onglet" value="hospitalisation">
                        <x-input-label value="Minimum facturé par hospitalisation" />
                        <div class="mt-1 flex items-center gap-2">
                            <x-text-input name="parametres[hospitalisation_minimum_nuitees]" type="number" min="0" max="10" step="1" :value="$minimumNuitees['valeur']" class="w-24" required />
                            <span class="text-sm text-slate-500">nuitée(s)</span>
                            <button class="ml-auto rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white">Enregistrer</button>
                        </div>
                        <p class="mt-2 text-[11px] text-slate-500">{{ $minimumNuitees['aide'] }} Par défaut : {{ $minimumNuitees['defaut'] }}.</p>
                    </form>
                </div>
            </x-card>

            <x-card title="Lits par catégorie" :subtitle="'Choisissez la catégorie de chaque lit. « Par défaut » = '.($defaut?->nom ?? 'catégorie par défaut').' ('.$fmt($defaut?->tarif_nuitee ?? config('gesthos.tarif_nuitee')).' '.$devise.' / nuitée).'">
                @if($blocs->isEmpty())
                    <x-empty title="Aucun lit" text="Ajoutez des lits depuis « Blocs & lits »." />
                @else
                    <form method="POST" action="{{ route('admin.reglages.lits') }}">
                        @csrf @method('PATCH')
                        <div class="space-y-5">
                            @foreach($blocs as $b)
                                <div x-data class="rounded-xl border border-slate-200">
                                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50 px-4 py-2.5">
                                        <p class="text-sm font-bold text-slate-800">{{ $b->nom }} <span class="font-normal text-slate-400">· {{ $b->lits->count() }} lit(s)</span></p>
                                        <label class="flex items-center gap-2 text-xs text-slate-500">Tout le bloc :
                                            <select class="rounded-lg border-slate-300 py-1 text-xs" @change="if ($event.target.value !== '__') { $root.querySelectorAll('select[data-lit]').forEach(s => s.value = $event.target.value); } $event.target.value = '__'">
                                                <option value="__">—</option>
                                                <option value="">Par défaut</option>
                                                @foreach($categories->where('actif', true) as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
                                            </select>
                                        </label>
                                    </div>
                                    <div class="grid grid-cols-1 gap-x-6 gap-y-2 p-4 sm:grid-cols-2">
                                        @foreach($b->lits as $lit)
                                            <div class="flex items-center gap-3 text-sm">
                                                <span class="w-20 font-mono text-xs font-bold text-slate-700">{{ $lit->numero }}</span>
                                                <x-badge :color="$lit->statutColor()" size="xs">{{ $lit->statutLabel() }}</x-badge>
                                                <select name="lits[{{ $lit->id }}]" data-lit class="ml-auto w-52 min-w-0 rounded-lg border-slate-300 py-1.5 text-xs" title="Catégorie du lit {{ $lit->numero }}">
                                                    <option value="">Par défaut</option>
                                                    @foreach($categories as $c)
                                                        @if($c->actif || (int) $lit->categorie_hospitalisation_id === $c->id)
                                                            <option value="{{ $c->id }}" @selected((int) $lit->categorie_hospitalisation_id === $c->id)>{{ $c->nom }}{{ $c->actif ? '' : ' (désactivée)' }}</option>
                                                        @endif
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                            <p class="text-xs text-slate-500">Un patient déjà hospitalisé garde le tarif de son entrée.</p>
                            <button class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Enregistrer les affectations</button>
                        </div>
                    </form>
                @endif
            </x-card>
        @endif

        {{-- =============================================================== EXAMENS --}}
        @if($onglet === 'examens')
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach($types as $cle => $libelle)
                    @php $n = $compteurs->get($cle); @endphp
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-card">
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ $libelle }}</p>
                        <p class="mt-1 text-2xl font-extrabold tabular-nums text-slate-900">{{ (int) ($n->actifs ?? 0) }} <span class="text-sm font-semibold text-slate-400">actif(s) sur {{ (int) ($n->n ?? 0) }}</span></p>
                    </div>
                @endforeach
            </div>

            <x-card title="Ajouter un examen au catalogue" subtitle="Le médecin le retrouve aussitôt dans la liste des examens, avec ce prix.">
                <form method="POST" action="{{ route('admin.reglages.examens.store') }}" class="grid gap-3 sm:grid-cols-12 sm:items-end">
                    @csrf
                    <input type="hidden" name="filtre_type" value="{{ $type }}">
                    <div class="sm:col-span-4"><x-input-label value="Type *" /><select name="type" class="{{ $champ }}">@foreach($types as $k => $l)<option value="{{ $k }}" @selected(old('type', $type ?? 'laboratoire') === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="sm:col-span-4"><x-input-label value="Libellé *" /><x-text-input name="libelle" :value="old('examen_id') ? '' : old('libelle')" class="mt-1 w-full" placeholder="ex. Ionogramme sanguin" required maxlength="150" /></div>
                    <div class="sm:col-span-2"><x-input-label :value="'Prix ('.$devise.') *'" /><x-text-input name="prix" type="number" min="0" step="1" :value="old('examen_id') ? '' : old('prix')" class="mt-1 w-full" required /></div>
                    <div class="sm:col-span-2"><button class="w-full rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Ajouter</button></div>
                </form>
            </x-card>

            <x-card title="Catalogue des examens" :padding="false">
                <x-slot:actions>
                    <form method="GET" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="onglet" value="examens">
                        <select name="type" class="rounded-lg border-slate-300 py-1.5 text-xs" onchange="this.form.submit()">
                            <option value="">Tous les types</option>
                            @foreach($types as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach
                        </select>
                        <input name="q" value="{{ $recherche }}" placeholder="Rechercher un examen" class="w-44 rounded-lg border-slate-300 py-1.5 text-xs">
                        <button class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-bold text-white">OK</button>
                    </form>
                </x-slot:actions>
                <div class="divide-y divide-slate-100">
                    @forelse($examens as $e)
                        <div x-data="{ edition: {{ $errors->any() && (int) old('examen_id') === $e->id ? 'true' : 'false' }} }" class="px-5 py-3" id="examen-{{ $e->id }}">
                            <div x-show="! edition" class="flex flex-wrap items-center gap-x-4 gap-y-2 {{ $e->actif ? '' : 'opacity-60' }}">
                                <span class="w-20 shrink-0"><x-badge :color="$e->type === 'laboratoire' ? 'amber' : 'cyan'" size="xs">{{ $e->type === 'laboratoire' ? 'Laboratoire' : 'Imagerie' }}</x-badge></span>
                                <p class="min-w-0 flex-1 text-sm font-semibold text-slate-900">{{ $e->libelle }} @unless($e->actif)<span class="ml-1 text-xs font-medium text-slate-400">(désactivé)</span>@endunless</p>
                                <p class="w-28 text-right font-bold tabular-nums">{{ $fmt($e->prix) }} <span class="text-xs font-semibold text-slate-400">{{ $devise }}</span></p>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="edition = true" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">Modifier</button>
                                    <form method="POST" action="{{ route('admin.reglages.examens.update', $e) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="type" value="{{ $e->type }}"><input type="hidden" name="libelle" value="{{ $e->libelle }}"><input type="hidden" name="prix" value="{{ (int) $e->prix }}">
                                        @unless($e->actif)<input type="hidden" name="actif" value="1">@endunless
                                        <input type="hidden" name="filtre_type" value="{{ $type }}">
                                        <button class="w-24 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">{{ $e->actif ? 'Désactiver' : 'Activer' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.reglages.examens.destroy', $e) }}" onsubmit="return confirm(@js('Supprimer « '.$e->libelle.' » du catalogue ? Les demandes déjà faites gardent leur prix.'))">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="filtre_type" value="{{ $type }}">
                                        <button class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Supprimer</button>
                                    </form>
                                </div>
                            </div>
                            <form x-show="edition" x-cloak method="POST" action="{{ route('admin.reglages.examens.update', $e) }}" class="grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-12 sm:items-end">
                                @csrf @method('PATCH')
                                <input type="hidden" name="filtre_type" value="{{ $type }}">
                                <input type="hidden" name="examen_id" value="{{ $e->id }}">
                                <div class="sm:col-span-4"><x-input-label value="Type" /><select name="type" class="{{ $champ }}">@foreach($types as $k => $l)<option value="{{ $k }}" @selected($e->type === $k)>{{ $l }}</option>@endforeach</select></div>
                                <div class="sm:col-span-4"><x-input-label value="Libellé" /><x-text-input name="libelle" :value="$e->libelle" class="mt-1 w-full" required maxlength="150" /></div>
                                <div class="sm:col-span-2"><x-input-label :value="'Prix ('.$devise.')'" /><x-text-input name="prix" type="number" min="0" step="1" :value="(int) $e->prix" class="mt-1 w-full" required /></div>
                                <label class="flex items-center gap-2 pb-2.5 text-sm sm:col-span-2"><input type="checkbox" name="actif" value="1" @checked($e->actif) class="rounded border-slate-300 text-indigo-600"> Actif</label>
                                <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-12">
                                    <p class="text-[11px] text-slate-400">Modifié le {{ $e->updated_at?->format('d/m/Y à H:i') }}@if($e->auteur) par {{ $e->auteur->name }}@endif</p>
                                    <div class="flex gap-2"><button type="button" @click="edition = false" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold">Annuler</button><button class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white">Enregistrer</button></div>
                                </div>
                            </form>
                        </div>
                    @empty
                        <div class="px-5 py-8"><x-empty title="Aucun examen" text="Aucun examen ne correspond à ce filtre." /></div>
                    @endforelse
                </div>
            </x-card>
            <p class="text-xs text-slate-500">Un examen désactivé n'est plus proposé aux médecins mais reste dans le catalogue. Un examen saisi par le médecin hors catalogue n'a pas de prix (0 {{ $devise }}). Les demandes déjà faites gardent le prix du moment de la demande.</p>
        @endif

        {{-- =============================================================== ASSURANCES --}}
        @if($onglet === 'assurances')
            @php
                $tauxChamps = function ($m = null) use ($categoriesAssurance) {
                    $champs = [];
                    foreach ($categoriesAssurance as $c => $libelle) {
                        $champs[$c] = ['libelle' => $libelle, 'valeur' => $m ? (int) $m->{'taux_'.$c} : (int) old('taux_'.$c, 0)];
                    }
                    return $champs;
                };
            @endphp
            <div class="rounded-2xl border border-violet-100 bg-violet-50/60 p-5 text-sm text-violet-950">
                <p class="font-bold">Comment la part de l'assurance est calculée</p>
                <p class="mt-1 text-violet-900/90">Chaque acte de la facture est pris en charge au taux de sa catégorie. Exemple : consultation 10 000 {{ $devise }} à 80 % → l'assurance paie 8 000 et le patient 2 000.
                    Un acte ajouté plus tard (examen, médicament, nuitée) a sa propre part, calculée à son ajout : ce qui est déjà réglé ne bouge pas.
                    Les médicaments qu'une mutuelle ne rembourse pas sont indiqués par le pharmacien (« Pharmacie › Remboursements »).</p>
            </div>

            <x-card title="Assurances et mutuelles" subtitle="Taux de prise en charge par catégorie d'actes (0 % = non couvert). À la caisse, choisir la mutuelle remplit ces taux ; le caissier peut les ajuster sur une facture." :padding="false">
                <div class="divide-y divide-slate-100">
                    @forelse($mutuelles as $mu)
                        <div x-data="{ edition: {{ $errors->any() && (int) old('mutuelle_id') === $mu->id ? 'true' : 'false' }} }" class="px-5 py-4" id="mutuelle-{{ $mu->id }}">
                            <div x-show="! edition" class="{{ $mu->actif ? '' : 'opacity-60' }}">
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                    <div class="min-w-0 flex-1">
                                        <p class="flex flex-wrap items-center gap-2 font-semibold text-slate-900">{{ $mu->nom }} @unless($mu->actif)<x-badge color="slate" size="xs">Désactivée</x-badge>@endunless</p>
                                        <p class="text-xs text-slate-500">{{ $mu->description ?: '—' }} · {{ $mu->patients_count }} patient(s) · {{ $mu->factures_count }} facture(s)</p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="edition = true" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">Modifier</button>
                                        @if($mu->factures_count === 0)
                                            <form method="POST" action="{{ route('admin.reglages.mutuelles.destroy', $mu) }}" onsubmit="return confirm(@js('Supprimer la mutuelle « '.$mu->nom.' » ?'))">
                                                @csrf @method('DELETE')
                                                <button class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50">Supprimer</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                                <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-5">
                                    @foreach($categoriesAssurance as $c => $libelle)
                                        @php $t = (int) $mu->{'taux_'.$c}; @endphp
                                        <div class="rounded-xl {{ $t > 0 ? 'bg-violet-50' : 'bg-slate-50' }} px-3 py-2">
                                            <p class="text-[10px] font-bold uppercase tracking-wide text-slate-500">{{ $libelle }}</p>
                                            <p class="text-lg font-extrabold tabular-nums {{ $t > 0 ? 'text-violet-800' : 'text-slate-400' }}">{{ $t }} %</p>
                                        </div>
                                    @endforeach
                                </div>
                                @if($mu->taux_medicament > 0)
                                    <p class="mt-2 text-xs text-slate-500">
                                        @if($mu->medicamentsExclus->isEmpty())
                                            Médicaments : tous remboursés (sauf ceux que le pharmacien a déclarés non remboursables pour toutes les assurances).
                                        @else
                                            Médicaments non remboursés par {{ $mu->nom }} ({{ $mu->medicamentsExclus->count() }}) : {{ $mu->medicamentsExclus->take(8)->map->libelle()->implode(', ') }}{{ $mu->medicamentsExclus->count() > 8 ? '…' : '' }}.
                                        @endif
                                    </p>
                                @endif
                            </div>
                            <form x-show="edition" x-cloak method="POST" action="{{ route('admin.reglages.mutuelles.update', $mu) }}" class="grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-10">
                                @csrf @method('PATCH')
                                <input type="hidden" name="mutuelle_id" value="{{ $mu->id }}">
                                <div class="sm:col-span-4"><x-input-label value="Nom *" /><x-text-input name="nom" :value="(int) old('mutuelle_id') === $mu->id ? old('nom', $mu->nom) : $mu->nom" class="mt-1 w-full" required maxlength="100" /></div>
                                <div class="sm:col-span-6"><x-input-label value="Description" /><x-text-input name="description" :value="$mu->description" class="mt-1 w-full" maxlength="255" /></div>
                                @foreach($tauxChamps($mu) as $c => $champ)
                                    <div class="sm:col-span-2"><x-input-label :value="$champ['libelle'].' (%)'" /><x-text-input :name="'taux_'.$c" type="number" min="0" max="100" step="1" :value="(int) old('mutuelle_id') === $mu->id ? old('taux_'.$c, $champ['valeur']) : $champ['valeur']" class="mt-1 w-full" required /></div>
                                @endforeach
                                <label class="flex items-center gap-2 text-sm sm:col-span-4"><input type="checkbox" name="actif" value="1" @checked($mu->actif) class="rounded border-slate-300 text-indigo-600"> Active (proposée à la caisse)</label>
                                <div class="flex items-center justify-end gap-2 sm:col-span-6">
                                    <button type="button" @click="edition = false" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold">Annuler</button>
                                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-bold text-white">Enregistrer</button>
                                </div>
                                <p class="text-[11px] text-slate-400 sm:col-span-10">Modifiée le {{ $mu->updated_at?->format('d/m/Y à H:i') }}@if($mu->auteur) par {{ $mu->auteur->name }}@endif. Les factures déjà émises gardent leurs taux.</p>
                            </form>
                        </div>
                    @empty
                        <div class="px-5 py-8"><x-empty title="Aucune mutuelle" text="Ajoutez les assurances avec lesquelles l'établissement travaille, avec leurs taux par catégorie." /></div>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('admin.reglages.mutuelles.store') }}" class="grid gap-3 border-t border-slate-100 px-5 py-4 sm:grid-cols-10 sm:items-end">
                    @csrf
                    <p class="text-sm font-bold text-slate-800 sm:col-span-10">Nouvelle assurance / mutuelle</p>
                    <div class="sm:col-span-4"><x-input-label value="Nom *" /><x-text-input name="nom" :value="old('mutuelle_id') ? '' : old('nom')" class="mt-1 w-full" placeholder="ex. INAM, CNSS, Mutuelle Santé Plus" required maxlength="100" /></div>
                    <div class="sm:col-span-6"><x-input-label value="Description" /><x-text-input name="description" :value="old('mutuelle_id') ? '' : old('description')" class="mt-1 w-full" maxlength="255" placeholder="facultatif : convention, contact…" /></div>
                    @foreach($tauxChamps() as $c => $champ)
                        <div class="sm:col-span-2"><x-input-label :value="$champ['libelle'].' (%) *'" /><x-text-input :name="'taux_'.$c" type="number" min="0" max="100" step="1" :value="old('mutuelle_id') ? 0 : $champ['valeur']" class="mt-1 w-full" required /></div>
                    @endforeach
                    <div class="sm:col-span-10 flex justify-end"><button class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Ajouter la mutuelle</button></div>
                </form>
            </x-card>

            <x-card title="Médicaments jamais remboursés" subtitle="Déclarés par le pharmacien : aucune assurance ne les prend en charge.">
                @if($nonRemboursables->isEmpty())
                    <p class="text-sm text-slate-500">Aucun pour l'instant.</p>
                @else
                    <p class="text-sm text-slate-700">{{ $nonRemboursables->map->libelle()->implode(', ') }}</p>
                @endif
            </x-card>
        @endif

        {{-- =============================================================== PARAMÈTRES --}}
        @if($onglet === 'parametres')
            <form method="POST" action="{{ route('admin.reglages.parametres') }}">
                @csrf @method('PATCH')
                <input type="hidden" name="onglet" value="parametres">
                <div class="space-y-6">
                    @foreach($groupes as $g => $titre)
                        @continue(! $parametres->has($g))
                        <x-card :title="$titre">
                            <div class="divide-y divide-slate-100">
                                @foreach($parametres[$g] as $p)
                                    <div class="grid gap-3 py-3 first:pt-0 last:pb-0 sm:grid-cols-12 sm:items-start">
                                        <div class="sm:col-span-6">
                                            <p class="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900">{{ $p['libelle'] }}
                                                @if($p['personnalise'])<x-badge color="indigo" size="xs">Modifié</x-badge>@endif
                                            </p>
                                            <p class="text-xs text-slate-500">{{ $p['aide'] }}</p>
                                        </div>
                                        <div class="sm:col-span-6">
                                            <div class="flex items-center gap-2">
                                                @if($p['type'] === 'texte')
                                                    <input name="parametres[{{ $p['cle'] }}]" value="{{ old('parametres.'.$p['cle'], $p['valeur']) }}" maxlength="{{ $p['max'] }}" required class="w-full rounded-lg border-slate-300 text-sm">
                                                @else
                                                    <input name="parametres[{{ $p['cle'] }}]" type="number" step="1" min="{{ $p['min'] }}" max="{{ $p['max'] }}" value="{{ old('parametres.'.$p['cle'], $p['valeur']) }}" required class="w-40 rounded-lg border-slate-300 text-sm tabular-nums">
                                                    <span class="whitespace-nowrap text-xs text-slate-500">{{ $p['type'] === 'montant' ? $devise : ($p['unite'] ?? '') }}</span>
                                                @endif
                                            </div>
                                            <p class="mt-1 text-[11px] text-slate-500">
                                                Par défaut : <span class="font-semibold text-slate-700">{{ $p['type'] === 'montant' ? $fmt($p['defaut']).' '.$devise : $p['defaut'].(isset($p['unite']) ? ' '.$p['unite'] : '') }}</span>
                                                @if($p['personnalise'])
                                                    · modifié le {{ $p['modifie_le']?->format('d/m/Y à H:i') }}@if($p['modifie_par']) par {{ $p['modifie_par'] }}@endif
                                                    · <button type="submit" form="reinit-{{ $p['cle'] }}" class="font-semibold text-indigo-600 hover:underline">Réinitialiser</button>
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </x-card>
                    @endforeach
                </div>
                <div class="sticky bottom-4 z-10 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white/95 px-5 py-3 shadow-lg backdrop-blur">
                    <p class="text-xs text-slate-500">Seules les valeurs changées sont enregistrées et inscrites au journal.</p>
                    <button class="rounded-xl bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Enregistrer les réglages</button>
                </div>
            </form>
            @foreach($parametres->flatten(1) as $p)
                @if($p['personnalise'])
                    <form id="reinit-{{ $p['cle'] }}" method="POST" action="{{ route('admin.reglages.parametres.reinitialiser', $p['cle']) }}" class="hidden" onsubmit="return confirm(@js('Revenir à la valeur par défaut pour « '.$p['libelle'].' » ?'))">@csrf @method('DELETE')<input type="hidden" name="onglet" value="parametres"></form>
                @endif
            @endforeach
        @endif
        </div>

        {{-- Colonne de droite : historique horodaté --}}
        <aside class="space-y-6">
            <x-card title="Dernières modifications" subtitle="Journal d'activité · réglages" :padding="false">
                <ul class="divide-y divide-slate-100">
                    @forelse($historique as $h)
                        <li class="px-5 py-3 text-sm">
                            <p class="text-slate-700">{{ $h->description }}</p>
                            <p class="mt-0.5 text-[11px] text-slate-400">{{ $h->created_at->format('d/m/Y à H:i') }} · {{ $h->user?->name ?? 'Système' }}</p>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-sm text-slate-500">Aucune modification pour l'instant.</li>
                    @endforelse
                </ul>
                <div class="border-t border-slate-100 px-5 py-3 text-right"><a href="{{ route('admin.journal', ['action' => 'reglages']) }}" class="text-xs font-semibold text-brand-600 hover:underline">Tout le journal</a></div>
            </x-card>
            <div class="rounded-2xl border border-indigo-100 bg-indigo-50/60 p-5 text-sm text-indigo-900">
                <p class="font-bold">Ce que ces réglages changent</p>
                <ul class="mt-2 list-disc space-y-1 pl-4 text-indigo-800/90">
                    <li>Consultation : le nouveau tarif vaut pour toute facture émise ou regénérée à partir de maintenant.</li>
                    <li>Examens : le prix est fixé au moment de la demande du médecin.</li>
                    <li>Hospitalisation : le tarif est fixé à l'entrée du patient dans le lit.</li>
                    <li>Assurances : les taux d'une mutuelle s'appliquent aux factures émises ensuite ; chaque nouvel acte reçoit sa part à son ajout.</li>
                    <li>Une facture déjà encaissée, même en partie, ne change jamais.</li>
                    <li>Les paramètres remplacent les valeurs du fichier <code class="text-xs">.env</code> ; « Réinitialiser » y revient.</li>
                </ul>
            </div>
        </aside>
    </div>
</x-app-layout>
