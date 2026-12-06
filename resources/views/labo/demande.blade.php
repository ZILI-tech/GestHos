<x-app-layout :title="$demande->libelle" :header="$demande->libelle.' — '.$demande->dossier->patient->name">
    @php $d = $demande->dossier; @endphp
    <x-page-header :title="$demande->libelle" :subtitle="$demande->typeLabel().' · '.$d->patient->name.' · '.$d->code_acces.' · demandé par Dr '.($demande->medecin?->name ?? '—').' le '.$demande->created_at->format('d/m/Y à H:i')">
        @if($demande->estUrgente())<x-badge color="red" size="md" dot>Urgent</x-badge>@endif
        <x-badge :color="$demande->statutColor()" size="md" dot>{{ $demande->statutLabel() }}</x-badge>
        <a href="{{ route('labo.dashboard') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Retour</a>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            @if($demande->details)<x-card title="Renseignements cliniques"><p class="text-sm text-slate-700 whitespace-pre-line">{{ $demande->details }}</p></x-card>@endif

            @php $horsCatalogue = (float) $demande->prix <= 0; @endphp
            @if($errors->has('prix') || $errors->has('statut'))<p class="rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ $errors->first('prix') ?: $errors->first('statut') }}</p>@endif
            @if($horsCatalogue && in_array($demande->statut, ['en_attente', 'en_cours'], true))
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p><span class="font-bold">Examen hors catalogue, sans tarif.</span> Indiquez son prix pour que la caisse puisse le facturer
                        (pour qu'il ait un tarif par défaut, le Directeur peut l'ajouter au catalogue dans « Tarifs &amp; réglages »).</p>
                    @if($demande->statut === 'en_attente')
                        <form method="POST" action="{{ route('labo.demandes.tarif', $demande) }}" class="mt-3 flex flex-wrap items-center gap-2">@csrf @method('PATCH')
                            <input type="number" name="prix" min="1" step="1" required value="{{ old('prix') }}" class="w-40 rounded-lg border-slate-300 text-sm" placeholder="Tarif">
                            <span class="text-xs">{{ config('gesthos.devise') }}</span>
                            <button class="rounded-lg bg-amber-600 px-3 py-2 text-xs font-bold text-white hover:bg-amber-700">Enregistrer le tarif</button>
                        </form>
                    @endif
                </div>
            @endif
            @if(in_array($demande->statut, ['en_attente', 'en_cours'], true))
                <x-card title="Publier le compte-rendu" subtitle="Le résultat est intégré au dossier patient et le médecin qui suit le patient est notifié immédiatement (celui qui a repris le patient en cas de transfert)." accent="emerald">
                    <form method="POST" action="{{ route('labo.demandes.publier', $demande) }}" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                        <div>
                            <div class="flex items-center justify-between"><label for="resultat" class="text-sm font-bold text-slate-800">Résultats *</label><x-dictee target="#resultat" /></div>
                            <textarea id="resultat" name="resultat" rows="8" required class="mt-2 w-full rounded-xl border-slate-300 font-mono text-sm" placeholder="Ex. : Hémoglobine 11,2 g/dL (N : 12-16) — Leucocytes 9 800/mm³ — Plaquettes 210 000/mm³...">{{ old('resultat') }}</textarea>
                        </div>
                        <div>
                            <div class="flex items-center justify-between"><label for="interpretation" class="text-sm font-bold text-slate-800">Interprétation / conclusion</label><x-dictee target="#interpretation" /></div>
                            <textarea id="interpretation" name="interpretation" rows="3" class="mt-2 w-full rounded-xl border-slate-300 text-sm">{{ old('interpretation') }}</textarea>
                        </div>
                        <div>
                            <label class="text-sm font-bold text-slate-800">Document joint (PDF, image, DICOM)</label>
                            <input type="file" name="fichier" accept=".pdf,.jpg,.jpeg,.png,.dcm" class="mt-2 block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
                            <p class="mt-1 text-xs text-slate-400">10 Mo max. Les images médicales au format DICOM (.dcm) sont acceptées telles quelles.</p>
                        </div>
                        @if($horsCatalogue)
                            <div>
                                <label for="prix" class="text-sm font-bold text-slate-800">Tarif de l'examen *</label>
                                <div class="mt-2 flex items-center gap-2"><input id="prix" type="number" name="prix" min="1" step="1" required value="{{ old('prix') }}" class="w-40 rounded-xl border-slate-300 text-sm"><span class="text-sm text-slate-500">{{ config('gesthos.devise') }}</span></div>
                                <p class="mt-1 text-xs text-slate-400">Facturé au patient par la caisse.</p>
                            </div>
                        @endif
                        <div class="flex items-center justify-between border-t border-slate-100 pt-4">
                            @if($demande->statut === 'en_attente')
                                <span class="text-xs text-slate-500">La publication vaut prise en charge.</span>
                            @else
                                <span class="text-xs text-slate-500">Pris en charge par {{ $demande->laborantin?->name }} {{ $demande->prise_en_charge_at?->diffForHumans() }}</span>
                            @endif
                            <button class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Publier et notifier le médecin</button>
                        </div>
                    </form>
                </x-card>
            @else
                <x-card title="Compte-rendu publié" :subtitle="'Par '.($demande->laborantin?->name ?? '—').' le '.$demande->publiee_at?->format('d/m/Y à H:i')" accent="emerald">
                    <pre class="whitespace-pre-wrap rounded-xl bg-slate-50 p-4 font-mono text-sm text-slate-800">{{ $demande->resultat }}</pre>
                    @if($demande->interpretation)<p class="mt-3 text-sm"><span class="font-bold">Interprétation :</span> {{ $demande->interpretation }}</p>@endif
                    @if($demande->fichier_path)<a href="{{ Storage::url($demande->fichier_path) }}" target="_blank" class="mt-3 inline-block rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ouvrir le document joint</a>@endif
                </x-card>
            @endif
        </div>

        <div class="space-y-6">
            <x-card title="Patient">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Nom</dt><dd class="font-semibold">{{ $d->patient->name }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Code</dt><dd class="font-mono">{{ $d->code_acces }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Âge / sexe</dt><dd>{{ $d->patient->age() !== null ? $d->patient->age().' ans' : '—' }} {{ $d->patient->sexe }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Bloc</dt><dd>{{ $d->bloc?->nom ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Tarif</dt><dd>{!! (float) $demande->prix > 0 ? number_format($demande->prix, 0, ',', ' ').' '.config('gesthos.devise') : '<span class="font-semibold text-amber-700">à fixer</span>' !!}</dd></div>
                </dl>
            </x-card>
            @if($historique->isNotEmpty())
                <x-card title="Autres examens de ce dossier" :padding="false">
                    <ul class="divide-y divide-slate-100">@foreach($historique as $h)<li class="flex items-center justify-between px-5 py-2.5 text-sm"><a href="{{ route('labo.demandes.show', $h) }}" class="hover:text-brand-600">{{ $h->libelle }}</a><x-badge :color="$h->statutColor()" size="xs">{{ $h->statutLabel() }}</x-badge></li>@endforeach</ul>
                </x-card>
            @endif
        </div>
    </div>
</x-app-layout>
