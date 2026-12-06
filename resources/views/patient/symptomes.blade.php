<x-app-layout title="Déclarer mes symptômes" header="Déclarer mes symptômes">
    <div class="mx-auto max-w-3xl">
        <x-page-header title="Décrivez ce que vous ressentez" subtitle="Au clavier ou à la voix. Ces informations sont transmises au secrétariat et au médecin qui vous prendra en charge." />

        @if($dossier && ! in_array($dossier->statut, [\App\Enums\StatutDossier::PreEnregistre, \App\Enums\StatutDossier::Admis], true))
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                Votre dossier <strong>{{ $dossier->code_acces }}</strong> est déjà pris en charge ({{ $dossier->statut->label() }}). Pour tout nouveau symptôme, adressez-vous directement au personnel soignant.
                <a href="{{ route('patient.dashboard') }}" class="mt-3 block font-semibold underline">Retour à mon espace</a>
            </div>
        @else
            @if($dossier)
                <div class="mb-5 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">Vous complétez votre dossier en cours <strong>{{ $dossier->code_acces }}</strong>.</div>
            @endif

            <x-card accent="brand">
                <form method="POST" action="{{ route('patient.symptomes.store') }}" class="space-y-6" x-data="{ source: 'clavier' }">
                    @csrf
                    <input type="hidden" name="source" :value="source">

                    <div>
                        <div class="flex items-center justify-between">
                            <label for="description" class="text-sm font-bold text-slate-800">Description des symptômes <span class="text-rose-500">*</span></label>
                            <div @click="source = 'dictee'"><x-dictee target="#description" /></div>
                        </div>
                        <textarea id="description" name="description" rows="6" required minlength="10"
                                  class="mt-2 w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500"
                                  placeholder="Ex. : Fièvre depuis 2 jours avec frissons, maux de tête intenses et vomissements ce matin...">{{ old('description') }}</textarea>
                        <p class="mt-1 text-xs text-slate-400">Précisez la localisation, l'intensité, la durée et ce qui aggrave ou soulage. Minimum 10 caractères.</p>
                        @error('description')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="text-sm font-bold text-slate-800">Comment évaluez-vous la gravité ? <span class="text-rose-500">*</span></label>
                        <x-choix-gravite class="mt-2" :selected="old('gravite', 'moyenne')" />
                        @error('gravite')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>

                    <div class="sm:w-1/2">
                        <label for="date_apparition" class="text-sm font-bold text-slate-800">Date d'apparition</label>
                        <input type="date" id="date_apparition" name="date_apparition" value="{{ old('date_apparition') }}" max="{{ date('Y-m-d') }}" class="mt-2 w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
                    </div>

                    @if(! $user->profilComplet())
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <p class="text-sm font-bold text-slate-800">Complétez votre identité (recommandé)</p>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                <input type="tel" name="telephone" value="{{ old('telephone', $user->telephone) }}" placeholder="Téléphone" class="rounded-lg border-slate-300 text-sm">
                                <input type="date" name="date_naissance" value="{{ old('date_naissance', $user->date_naissance?->format('Y-m-d')) }}" max="{{ date('Y-m-d') }}" class="rounded-lg border-slate-300 text-sm">
                                <select name="sexe" class="rounded-lg border-slate-300 text-sm">
                                    <option value="">Sexe</option>
                                    <option value="M" @selected(old('sexe', $user->sexe) === 'M')>Masculin</option>
                                    <option value="F" @selected(old('sexe', $user->sexe) === 'F')>Féminin</option>
                                </select>
                            </div>
                        </div>
                    @endif

                    <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-5">
                        <a href="{{ route('patient.dashboard') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-800">Annuler</a>
                        <button type="submit" class="rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-6 py-3 text-sm font-bold text-white shadow hover:opacity-95">
                            {{ $dossier ? 'Ajouter à mon dossier' : 'Transmettre et obtenir mon code d\'accès' }}
                        </button>
                    </div>
                </form>
            </x-card>
        @endif
    </div>
</x-app-layout>
