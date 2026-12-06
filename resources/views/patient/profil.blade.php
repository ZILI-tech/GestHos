<x-app-layout title="Mon profil médical" header="Mon profil médical">
    <div class="mx-auto max-w-3xl">
        <x-page-header title="Mon profil médical" subtitle="Identité, contacts, antécédents et affiliation assurance (tiers-payant)." />
        <x-card accent="brand">
            <form method="POST" action="{{ route('patient.profil.update') }}" class="space-y-6">
                @csrf @method('PATCH')
                <div>
                    <h4 class="text-sm font-bold text-slate-800">Identité</h4>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2"><x-input-label for="name" value="Nom complet *" /><x-text-input id="name" name="name" class="mt-1 w-full" :value="old('name', $user->name)" required /></div>
                        <div><x-input-label for="telephone" value="Téléphone *" /><x-text-input id="telephone" name="telephone" type="tel" class="mt-1 w-full" :value="old('telephone', $user->telephone)" required /></div>
                        <div><x-input-label for="date_naissance" value="Date de naissance *" /><x-text-input id="date_naissance" name="date_naissance" type="date" class="mt-1 w-full" :value="old('date_naissance', $user->date_naissance?->format('Y-m-d'))" max="{{ date('Y-m-d') }}" required /></div>
                        <div>
                            <x-input-label for="sexe" value="Sexe *" />
                            <select id="sexe" name="sexe" class="mt-1 w-full rounded-md border-slate-300 text-sm shadow-sm" required>
                                <option value="">—</option>
                                <option value="M" @selected(old('sexe', $user->sexe) === 'M')>Masculin</option>
                                <option value="F" @selected(old('sexe', $user->sexe) === 'F')>Féminin</option>
                            </select>
                        </div>
                        <div><x-input-label for="piece_identite" value="Pièce d'identité (n°)" /><x-text-input id="piece_identite" name="piece_identite" class="mt-1 w-full" :value="old('piece_identite', $user->piece_identite)" /></div>
                        <div class="sm:col-span-2"><x-input-label for="adresse" value="Adresse" /><x-text-input id="adresse" name="adresse" class="mt-1 w-full" :value="old('adresse', $user->adresse)" /></div>
                    </div>
                </div>
                <div class="border-t border-slate-100 pt-6">
                    <h4 class="text-sm font-bold text-slate-800">Informations médicales</h4>
                    <p class="text-xs text-slate-500">Utilisées par le contrôle de sécurité médicamenteuse lors des prescriptions.</p>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="groupe_sanguin" value="Groupe sanguin" />
                            <select id="groupe_sanguin" name="groupe_sanguin" class="mt-1 w-full rounded-md border-slate-300 text-sm shadow-sm">
                                <option value="">Inconnu</option>
                                @foreach(['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $g)<option value="{{ $g }}" @selected(old('groupe_sanguin', $user->groupe_sanguin) === $g)>{{ $g }}</option>@endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2"><x-input-label for="allergies" value="Allergies connues (séparées par des virgules)" /><textarea id="allergies" name="allergies" rows="2" class="mt-1 w-full rounded-md border-slate-300 text-sm shadow-sm" placeholder="Ex. : pénicilline, arachide">{{ old('allergies', $user->allergies) }}</textarea></div>
                        <div class="sm:col-span-2"><x-input-label for="antecedents" value="Antécédents médicaux" /><textarea id="antecedents" name="antecedents" rows="3" class="mt-1 w-full rounded-md border-slate-300 text-sm shadow-sm" placeholder="Ex. : hypertension, diabète de type 2, opération de l'appendicite en 2019">{{ old('antecedents', $user->antecedents) }}</textarea></div>
                    </div>
                </div>
                <div class="border-t border-slate-100 pt-6">
                    <h4 class="text-sm font-bold text-slate-800">Assurance / mutuelle (tiers-payant)</h4>
                    <div class="mt-3 grid gap-4 sm:grid-cols-3">
                        <div><x-input-label for="assurance_nom" value="Organisme" /><x-text-input id="assurance_nom" name="assurance_nom" list="mutuelles-gesthos" autocomplete="off" class="mt-1 w-full" :value="old('assurance_nom', $user->assurance_nom)" placeholder="Ex. : INAM, mutuelle..." />
                            <datalist id="mutuelles-gesthos">@foreach(\App\Models\Mutuelle::actives()->pluck('nom') as $nomMutuelle)<option value="{{ $nomMutuelle }}">@endforeach</datalist></div>
                        <div><x-input-label for="numero_assurance" value="N° d'affiliation" /><x-text-input id="numero_assurance" name="numero_assurance" class="mt-1 w-full" :value="old('numero_assurance', $user->numero_assurance)" /></div>
                        <div><x-input-label for="taux_couverture" value="Taux de prise en charge (%)" /><x-text-input id="taux_couverture" name="taux_couverture" type="number" min="0" max="100" class="mt-1 w-full" :value="old('taux_couverture', $user->taux_couverture)" /></div>
                    </div>
                </div>
                <div class="flex justify-end gap-3 border-t border-slate-100 pt-5">
                    <a href="{{ route('patient.dashboard') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Annuler</a>
                    <button class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-700">Enregistrer</button>
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>
