<x-app-layout title="Admission directe" header="Admission directe / urgence">
    <div class="mx-auto max-w-3xl">
        <x-page-header title="Admission directe" subtitle="Patient sans pré-enregistrement : saisie (ou dictée) de l'identité, de l'accompagnant et du motif. Le protocole d'urgence oriente en priorité vers le bloc des urgences." />
        <x-card accent="brand">
            {{-- autocomplete="off" : le navigateur ne doit pas pré-remplir l'identité d'un autre patient --}}
            <form method="POST" action="{{ route('secretariat.admission.directe.store') }}" class="space-y-6" autocomplete="off"
                  x-data="{ mode: '{{ old('mode_admission', 'direct') }}', assurance: {{ old('assurance_nom') ? 'true' : 'false' }} }">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <label class="cursor-pointer rounded-xl border-2 p-4 transition" :class="mode === 'direct' ? 'border-brand-500 bg-brand-50' : 'border-slate-200'">
                        <input type="radio" name="mode_admission" value="direct" x-model="mode" class="sr-only"><span class="block font-bold">Admission standard</span><span class="text-xs text-slate-500">Consultation, triage normal</span>
                    </label>
                    <label class="cursor-pointer rounded-xl border-2 p-4 transition" :class="mode === 'urgence' ? 'border-red-500 bg-red-50' : 'border-slate-200'">
                        <input type="radio" name="mode_admission" value="urgence" x-model="mode" class="sr-only"><span class="block font-bold text-red-700">Protocole d'urgence</span><span class="text-xs text-slate-500">Circuit direct vers les urgences</span>
                    </label>
                </div>

                <div>
                    <h4 class="text-sm font-bold text-slate-800">Identité du patient</h4>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2"><x-input-label for="name" value="Nom complet du patient *" /><x-text-input id="name" name="name" class="mt-1 w-full" :value="old('name')" required autofocus autocomplete="off" /></div>
                        <div><x-input-label for="telephone" value="Téléphone" /><x-text-input id="telephone" name="telephone" class="mt-1 w-full" :value="old('telephone')" autocomplete="off" /></div>
                        <div>
                            <x-input-label for="email" value="E-mail du patient (facultatif)" />
                            <x-text-input id="email" name="email" type="email" class="mt-1 w-full" :value="old('email')" autocomplete="off" placeholder="Laisser vide si le patient n'a pas de compte" />
                            <p class="mt-1 text-[11px] text-slate-500">Uniquement s'il possède déjà un compte patient : le dossier y sera rattaché si le nom correspond.</p>
                            @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div><x-input-label for="date_naissance" value="Date de naissance" /><x-text-input id="date_naissance" name="date_naissance" type="date" class="mt-1 w-full" :value="old('date_naissance')" max="{{ date('Y-m-d') }}" autocomplete="off" /></div>
                        <div><x-input-label for="sexe" value="Sexe" /><select id="sexe" name="sexe" class="mt-1 w-full rounded-md border-slate-300 text-sm shadow-sm"><option value="">—</option><option value="M" @selected(old('sexe') === 'M')>Masculin</option><option value="F" @selected(old('sexe') === 'F')>Féminin</option></select></div>
                        <div class="sm:col-span-2"><x-input-label for="accompagnant" value="Accompagnant (nom, lien, téléphone)" /><x-text-input id="accompagnant" name="accompagnant" class="mt-1 w-full" :value="old('accompagnant')" autocomplete="off" /></div>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                    <label class="flex cursor-pointer items-center gap-2 text-sm font-bold text-slate-800">
                        <input type="checkbox" x-model="assurance" class="rounded border-slate-300 text-brand-600"> Le patient est assuré (tiers-payant)
                    </label>
                    <div x-show="assurance" x-cloak class="mt-3 grid gap-3 sm:grid-cols-3">
                        <div><x-input-label for="assurance_nom" value="Nom de l'assurance" /><x-text-input id="assurance_nom" name="assurance_nom" list="assurances-connues" class="mt-1 w-full" :value="old('assurance_nom')" autocomplete="off" placeholder="INAM, mutuelle…" ::disabled="! assurance" /></div>
                        <div><x-input-label for="numero_assurance" value="N° d'assuré" /><x-text-input id="numero_assurance" name="numero_assurance" class="mt-1 w-full" :value="old('numero_assurance')" autocomplete="off" ::disabled="! assurance" /></div>
                        <div><x-input-label for="taux_couverture" value="Part de l'assurance (%)" /><x-text-input id="taux_couverture" name="taux_couverture" type="number" min="0" max="100" class="mt-1 w-full" :value="old('taux_couverture')" placeholder="ex. 80" ::disabled="! assurance" /></div>
                        <datalist id="assurances-connues">@foreach($assurances as $a)<option value="{{ $a }}">@endforeach</datalist>
                        <p class="sm:col-span-3 text-[11px] text-slate-500">La caisse pourra ajuster le nom et la part (en % ou en montant) au moment de la facture.</p>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between"><label for="motif" class="text-sm font-bold text-slate-800">Motif de venue / symptômes *</label><x-dictee target="#motif" /></div>
                    <textarea id="motif" name="motif" rows="4" required class="mt-2 w-full rounded-xl border-slate-300 text-sm" placeholder="Décrivez le motif, les symptômes et les circonstances...">{{ old('motif') }}</textarea>
                </div>

                <div>
                    <label class="text-sm font-bold text-slate-800">Gravité apparente * <span class="font-normal text-slate-500">— elle sera la gravité retenue du dossier (l'IA ne fait que conseiller)</span></label>
                    <x-choix-gravite class="mt-2" :selected="old('gravite', 'moyenne')" />
                    @error('gravite')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-100 pt-5">
                    <a href="{{ route('secretariat.dashboard') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Annuler</a>
                    <button class="rounded-xl px-5 py-2.5 text-sm font-bold text-white" :class="mode === 'urgence' ? 'bg-red-600 hover:bg-red-700' : 'bg-brand-600 hover:bg-brand-700'" x-text="mode === 'urgence' ? 'Ouvrir en URGENCE' : 'Ouvrir le dossier'"></button>
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>
