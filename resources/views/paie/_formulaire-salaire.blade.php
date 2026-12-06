{{-- Formulaire du dossier salarial d'un employé (Directeur uniquement) avec suggestion de l'IA. Variables : $u, $p --}}
@php use App\Models\ProfilSalarial; $devise = config('gesthos.devise'); @endphp
<form method="POST" action="{{ route('admin.salaires.update', $u) }}" x-data="suggestionIa(@js(route('admin.salaires.suggestion', $u)))" class="space-y-4">
    @csrf @method('PATCH')
    <input type="hidden" name="source" :value="source">
    <input type="hidden" name="role" value="{{ request('role') }}">

    <div class="grid gap-3 rounded-2xl bg-white p-4 ring-1 ring-slate-200 sm:grid-cols-3">
        <div>
            <label class="text-xs font-bold text-slate-600">Salaire de base mensuel ({{ $devise }}) *</label>
            <input type="number" name="salaire_base" min="0" step="1" required value="{{ (int) $p->salaire_base }}" class="mt-1 w-full rounded-lg border-slate-300 text-lg font-extrabold tabular-nums">
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">Prime par jour de garde ({{ $devise }}) *</label>
            <input type="number" name="prime_garde_unitaire" min="0" step="1" required value="{{ (int) $p->prime_garde_unitaire }}" class="mt-1 w-full rounded-lg border-slate-300 font-bold tabular-nums">
            <p class="mt-1 text-[11px] text-slate-500">Prime de garde du mois = jours de garde × ce montant.</p>
        </div>
        <div class="flex items-center">
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700"><input type="checkbox" name="inclus_paie" value="1" @checked($p->inclus_paie) class="rounded border-slate-300 text-brand-600"> Inclus dans la paie mensuelle</label>
        </div>
    </div>

    <div class="grid gap-3 sm:grid-cols-4">
        <div>
            <label class="text-xs font-bold text-slate-600">Niveau d'études</label>
            <select name="niveau_etude" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">—</option>@foreach(ProfilSalarial::NIVEAUX as $k => $v)<option value="{{ $k }}" @selected($p->niveau_etude === $k)>{{ $v }}</option>@endforeach</select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">Statut</label>
            <select name="statut_emploi" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@foreach(ProfilSalarial::STATUTS as $k => $v)<option value="{{ $k }}" @selected($p->statut_emploi === $k)>{{ $v }}</option>@endforeach</select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">Années d'exercice du métier</label>
            <input type="number" name="annees_experience" min="0" max="60" value="{{ (int) $p->annees_experience }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">Date d'embauche</label>
            <input type="date" name="date_embauche" max="{{ date('Y-m-d') }}" value="{{ $p->date_embauche?->format('Y-m-d') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">Responsabilités</label>
            <select name="responsabilite" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@foreach(ProfilSalarial::RESPONSABILITES as $k => $v)<option value="{{ $k }}" @selected($p->responsabilite === $k)>{{ $v }}</option>@endforeach</select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">Temps de travail (%)</label>
            <input type="number" name="temps_travail" min="10" max="100" value="{{ (int) ($p->temps_travail ?: 100) }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="text-xs font-bold text-slate-600">Spécialité</label>
            <input name="specialite" value="{{ $p->specialite }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="ex. Pédiatrie, biologie médicale…">
        </div>
        <div class="sm:col-span-4">
            <label class="text-xs font-bold text-slate-600">Diplômes et certifications <span class="font-normal text-slate-400">(un par ligne)</span></label>
            <textarea name="diplomes" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Doctorat en médecine&#10;DU d'échographie">{{ $p->diplomes }}</textarea>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">Mode de versement</label>
            <select name="mode_versement" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@foreach(ProfilSalarial::MODES_VERSEMENT as $k => $v)<option value="{{ $k }}" @selected($p->mode_versement === $k)>{{ $v }}</option>@endforeach</select>
        </div>
        <div>
            <label class="text-xs font-bold text-slate-600">RIB / n° Mobile Money</label>
            <input name="coordonnees_versement" value="{{ $p->coordonnees_versement }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
        </div>
        <div class="sm:col-span-2">
            <label class="text-xs font-bold text-slate-600">Motif de la modification <span class="font-normal text-slate-400">(conservé dans l'historique)</span></label>
            <input name="motif" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="ex. Revalorisation annuelle, promotion…">
        </div>
    </div>

    {{-- Assistant IA --}}
    <div class="rounded-2xl border border-violet-200 bg-violet-50/60 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-bold text-violet-900">Assistant IA — suggestion de salaire</p>
                <p class="text-xs text-violet-800/80">Selon la fonction, le niveau d'études, les diplômes, le statut, l'expérience, l'ancienneté, les responsabilités et le temps de travail saisis ci-dessus.</p>
            </div>
            <button type="button" @click="suggerer()" :disabled="chargement" class="inline-flex items-center gap-2 rounded-xl bg-violet-600 px-4 py-2 text-sm font-bold text-white hover:bg-violet-700 disabled:opacity-60">
                <span x-show="chargement" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>
                <span x-text="resultat ? 'Recalculer la suggestion' : 'Demander une suggestion à l\'IA'">Demander une suggestion à l'IA</span>
            </button>
        </div>
        <p x-show="erreur" x-text="erreur" class="mt-2 text-xs text-rose-600"></p>
        <template x-if="resultat">
            <div class="mt-4 grid gap-4 lg:grid-cols-5">
                <div class="rounded-xl bg-white p-4 ring-1 ring-violet-200 lg:col-span-2">
                    <p class="text-xs font-bold uppercase text-violet-700">Salaire suggéré</p>
                    <p class="mt-1 text-3xl font-extrabold tabular-nums text-slate-900"><span x-text="fmt(resultat.montant)"></span> <span class="text-sm font-semibold text-slate-500">{{ $devise }}</span></p>
                    <p class="text-xs text-slate-500">Fourchette : <span x-text="fmt(resultat.min)"></span> – <span x-text="fmt(resultat.max)"></span> · confiance <span class="font-semibold" x-text="resultat.confiance"></span></p>
                    <template x-if="resultat.collegues"><p class="mt-1 text-xs text-slate-500">Collègues de même fonction : <span x-text="fmt(resultat.collegues.min)"></span> → <span x-text="fmt(resultat.collegues.max)"></span> (médiane <span x-text="fmt(resultat.collegues.mediane)"></span>)</p></template>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" @click="appliquer()" class="rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-violet-700">Appliquer ce salaire</button>
                        <button type="button" @click="appliquerPrimeGarde()" class="rounded-lg border border-violet-300 bg-white px-3 py-1.5 text-xs font-semibold text-violet-800 hover:bg-violet-50">Prime de garde suggérée : <span x-text="fmt(resultat.prime_garde)"></span></button>
                    </div>
                    <p x-show="source === 'ia'" class="mt-2 text-[11px] font-semibold text-violet-700">Montant appliqué — vérifiez puis enregistrez.</p>
                </div>
                <div class="rounded-xl bg-white p-4 ring-1 ring-violet-200 lg:col-span-3">
                    <p class="text-xs font-bold uppercase text-violet-700">Comment l'IA a calculé</p>
                    <ul class="mt-2 space-y-1.5 text-xs">
                        <template x-for="(d, i) in resultat.details" :key="i">
                            <li class="flex items-start justify-between gap-3"><span><span class="font-semibold text-slate-800" x-text="d.libelle"></span> <span class="text-slate-500" x-text="'— ' + d.detail"></span></span><span class="whitespace-nowrap font-bold tabular-nums" :class="d.effet.startsWith('−') ? 'text-rose-600' : 'text-emerald-700'" x-text="d.effet"></span></li>
                        </template>
                    </ul>
                    <p class="mt-3 text-[11px] text-slate-500" x-text="resultat.explication"></p>
                </div>
            </div>
        </template>
    </div>

    <div class="flex items-center justify-end gap-3">
        <p class="text-xs text-slate-500">Enregistrement horodaté et transmis immédiatement au comptable (lecture seule).</p>
        <button class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-700">Enregistrer le dossier salarial</button>
    </div>
</form>
