<x-app-layout title="Congés & permissions" header="Congés & permissions">
    @php
        $champ = 'mt-1 w-full rounded-lg border-slate-300 text-sm';
        $enCours = $demandes->where('statut', 'en_attente')->count();
        $typeInitial = old('type', 'conge');
    @endphp
    <x-page-header title="Congés & permissions" subtitle="Remplissez la demande : elle part directement au Directeur, qui l'accorde ou la refuse. Vous êtes prévenu de sa décision." />

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat label="Demandes en attente" :value="$enCours" color="amber" />
        <x-stat :label="'Jours de congé accordés en '.$annee" :value="rtrim(rtrim(number_format($joursAccordes, 1, ',', ''), '0'), ',')" color="emerald" />
        <x-stat label="Demandes envoyées" :value="$demandes->count()" color="brand" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-5">
        {{-- Demande pré-remplie --}}
        <x-card title="Nouvelle demande" subtitle="Vos informations sont déjà remplies ; complétez la demande et envoyez-la." accent="brand" class="xl:col-span-3">
            <form method="POST" action="{{ route('absences.store') }}" class="space-y-5"
                  x-data="{
                      type: @js($typeInitial), debut: @js(old('date_debut', today()->toDateString())), fin: @js(old('date_fin', today()->toDateString())),
                      urgente: {{ old('urgente') ? 'true' : 'false' }},
                      demain: @js(today()->addDay()->toDateString()),
                      get memeJour() { return this.debut && this.debut === this.fin; },
                      get urgenceAuto() { return this.type === 'permission' && this.debut && this.debut <= this.demain; },
                      get jours() { if (! this.debut || ! this.fin || this.fin < this.debut) return 0; return Math.round((new Date(this.fin) - new Date(this.debut)) / 86400000) + 1; }
                  }">
                @csrf
                <div class="grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-3">
                    <div><p class="text-[11px] font-bold uppercase text-slate-500">Employé</p><p class="font-semibold text-slate-900">{{ $user->name }}</p></div>
                    <div><p class="text-[11px] font-bold uppercase text-slate-500">Fonction</p><p class="font-semibold text-slate-900">{{ $user->roleLabel() }}@if($user->bloc) · {{ $user->bloc->nom }}@endif</p></div>
                    <div><p class="text-[11px] font-bold uppercase text-slate-500">Destinataire</p><p class="font-semibold text-slate-900">Le Directeur</p></div>
                </div>

                <div>
                    <p class="text-xs font-bold text-slate-600">Je demande *</p>
                    <div class="mt-1 grid grid-cols-2 gap-2">
                        @foreach($types as $k => $l)
                            <label class="cursor-pointer rounded-xl border-2 p-3 text-sm transition" :class="type === '{{ $k }}' ? 'border-brand-500 bg-brand-50' : 'border-slate-200 hover:border-slate-300'">
                                <input type="radio" name="type" value="{{ $k }}" x-model="type" class="sr-only">
                                <span class="block font-bold text-slate-900">{{ $k === 'conge' ? 'Un congé' : 'Une permission' }}</span>
                                <span class="text-xs text-slate-500">{{ $k === 'conge' ? 'Annuel, maladie, maternité…, plusieurs jours' : 'Absence courte : quelques heures ou jours (10 au plus)' }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="text-xs font-bold text-slate-600">Nature *</label>
                        @foreach($natures as $t => $liste)
                            <select name="nature" class="{{ $champ }}" x-show="type === '{{ $t }}'" :disabled="type !== '{{ $t }}'" required>
                                @foreach($liste as $k => $l)<option value="{{ $k }}" @selected(old('nature') === $k)>{{ $l }}</option>@endforeach
                            </select>
                        @endforeach
                    </div>
                    <div><label class="text-xs font-bold text-slate-600">Du *</label><input type="date" name="date_debut" x-model="debut" min="{{ today()->toDateString() }}" class="{{ $champ }}" required></div>
                    <div><label class="text-xs font-bold text-slate-600">Au (inclus) *</label><input type="date" name="date_fin" x-model="fin" :min="debut" class="{{ $champ }}" required></div>
                    <template x-if="type === 'permission' && memeJour">
                        <div class="grid grid-cols-2 gap-4 sm:col-span-2">
                            <div><label class="text-xs font-bold text-slate-600">De (heure, facultatif)</label><input type="time" name="heure_debut" value="{{ old('heure_debut') }}" class="{{ $champ }}"></div>
                            <div><label class="text-xs font-bold text-slate-600">À</label><input type="time" name="heure_fin" value="{{ old('heure_fin') }}" class="{{ $champ }}"></div>
                        </div>
                    </template>
                    <p class="text-xs text-slate-500 sm:col-span-2" x-show="jours > 0">Durée : <b x-text="jours"></b> jour(s) calendaire(s).</p>
                </div>

                <div>
                    <div class="flex items-center justify-between"><label class="text-xs font-bold text-slate-600">Motif *</label><x-dictee target="#motif-absence" /></div>
                    <textarea id="motif-absence" name="motif" rows="3" class="{{ $champ }}" required minlength="5" placeholder="Expliquez brièvement la raison de votre demande">{{ old('motif') }}</textarea>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="text-xs font-bold text-slate-600">Remplacé(e) par (facultatif)</label><input name="interim" value="{{ old('interim') }}" maxlength="150" class="{{ $champ }}" placeholder="Collègue qui assure votre service"></div>
                    <div><label class="text-xs font-bold text-slate-600">Joignable au (facultatif)</label><input name="contact" value="{{ old('contact', $user->telephone) }}" maxlength="60" class="{{ $champ }}"></div>
                </div>

                <div x-show="type === 'permission'" class="rounded-xl border p-4 text-sm transition" :class="(urgente || urgenceAuto) ? 'border-red-300 bg-red-50' : 'border-slate-200'">
                    <label class="flex items-start gap-3">
                        <input type="checkbox" name="urgente" value="1" x-model="urgente" class="mt-0.5 rounded border-slate-300 text-red-600">
                        <span><b class="text-red-700">Permission urgente</b> — à valider immédiatement ou dans la journée. Le Directeur reçoit une alerte rouge, avec un signal sonore.</span>
                    </label>
                    <p x-show="urgenceAuto && ! urgente" class="mt-2 text-xs font-semibold text-red-700">Cette permission commence aujourd'hui ou demain : elle sera envoyée en urgence.</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                    <p class="text-xs text-slate-500">Un document de demande numéroté est créé ; vous pourrez l'imprimer.</p>
                    <button class="rounded-xl px-5 py-2.5 text-sm font-bold text-white" :class="type === 'permission' && (urgente || urgenceAuto) ? 'bg-red-600 hover:bg-red-700' : 'bg-brand-600 hover:bg-brand-700'"
                            x-text="type === 'permission' && (urgente || urgenceAuto) ? 'Envoyer en urgence au Directeur' : 'Envoyer au Directeur'">Envoyer au Directeur</button>
                </div>
            </form>
        </x-card>

        {{-- Mes demandes --}}
        <x-card title="Mes demandes" :padding="false" class="xl:col-span-2">
            <ul class="divide-y divide-slate-100">
                @forelse($demandes as $d)
                    <li class="px-5 py-4 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-slate-500">{{ $d->numero }}</span>
                            <x-badge :color="$d->statutColor()" size="xs" dot>{{ $d->statutLabel() }}</x-badge>
                            @if($d->urgente)<x-badge color="red" size="xs">Urgente</x-badge>@endif
                        </div>
                        <p class="mt-1 font-semibold text-slate-900">{{ $d->natureLabel() }}</p>
                        <p class="text-xs text-slate-500">{{ ucfirst($d->periodeLibelle()) }} · {{ $d->dureeLibelle() }}</p>
                        @if($d->decision_at)
                            <p class="mt-1 text-xs text-slate-500">{{ $d->statut === 'approuvee' ? 'Accordée' : 'Refusée' }} le {{ $d->decision_at->format('d/m/Y à H:i') }}@if($d->decision_commentaire) — « {{ $d->decision_commentaire }} »@endif</p>
                        @endif
                        <div class="mt-2 flex items-center gap-3 text-xs font-semibold">
                            <a href="{{ route('absences.document', $d) }}" target="_blank" class="text-brand-600 hover:underline">Document</a>
                            @if($d->estEnAttente())
                                <form method="POST" action="{{ route('absences.annuler', $d) }}" onsubmit="return confirm('Annuler la demande {{ $d->numero }} ?')">@csrf<button class="text-rose-600 hover:underline">Annuler</button></form>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-5 py-10"><x-empty title="Aucune demande" text="Vos demandes de congé et de permission, et la décision du Directeur, s'afficheront ici." /></li>
                @endforelse
            </ul>
        </x-card>
    </div>
</x-app-layout>
