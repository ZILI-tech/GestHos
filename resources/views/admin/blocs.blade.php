<x-app-layout title="Blocs & lits" header="Blocs / secteurs de l'hôpital">
    <x-page-header title="Blocs & secteurs" subtitle="Créez les blocs, définissez leur capacité, puis affectez-leur médecins et lits.">
        <button x-data @click="$dispatch('open-modal', 'nouveau-bloc')" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700">+ Nouveau bloc</button>
    </x-page-header>

    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        @foreach($blocs as $b)
            @php $taux = $b->capacite > 0 ? (int) round($b->dossiers_occupants_count / $b->capacite * 100) : 100; @endphp
            <a href="{{ route('admin.blocs.show', $b) }}" class="group relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-card transition hover:border-brand-300 hover:shadow-md {{ $b->actif ? '' : 'opacity-60' }}">
                <span class="absolute inset-x-0 top-0 h-1 bg-{{ $b->couleur ?: 'blue' }}-500"></span>
                <div class="flex items-start justify-between gap-3">
                    <div><p class="font-mono text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $b->code }}</p><h3 class="text-lg font-extrabold text-slate-900 group-hover:text-brand-700">{{ $b->nom }}</h3><p class="text-xs text-slate-500">{{ $types[$b->type] ?? $b->type }}@if($b->etage) · étage {{ $b->etage }}@endif</p></div>
                    @if(! $b->actif)<x-badge color="slate" size="xs">Désactivé</x-badge>@else<x-badge :color="$taux >= 90 ? 'red' : ($taux >= 60 ? 'amber' : 'emerald')" size="xs" dot>{{ $taux }}%</x-badge>@endif
                </div>
                <dl class="mt-4 grid grid-cols-3 gap-2 text-center text-xs">
                    <div class="rounded-lg bg-slate-50 p-2"><dt class="text-slate-500">Présents</dt><dd class="text-lg font-extrabold tabular-nums">{{ $b->dossiers_occupants_count }}<span class="text-xs font-normal text-slate-400">/{{ $b->capacite }}</span></dd></div>
                    <div class="rounded-lg bg-slate-50 p-2"><dt class="text-slate-500">Médecins</dt><dd class="text-lg font-extrabold tabular-nums">{{ $b->medecins_count }}</dd></div>
                    <div class="rounded-lg bg-slate-50 p-2"><dt class="text-slate-500">Lits</dt><dd class="text-lg font-extrabold tabular-nums">{{ $b->lits_count }}</dd></div>
                </dl>
                @if($b->description)<p class="mt-3 text-xs text-slate-500">{{ $b->description }}</p>@endif
            </a>
        @endforeach
        @if($blocs->isEmpty())<div class="sm:col-span-2 xl:col-span-3"><x-empty title="Aucun bloc" text="Commencez par créer les blocs / secteurs de l'hôpital (Urgences, Médecine générale, Pédiatrie...)." /></div>@endif
    </div>

    <x-modal name="nouveau-bloc" focusable>
        <form method="POST" action="{{ route('admin.blocs.store') }}" class="p-6 space-y-4">
            @csrf
            <h3 class="text-lg font-bold">Nouveau bloc / secteur</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2"><x-input-label value="Nom *" /><x-text-input name="nom" class="mt-1 w-full" placeholder="Urgences, Cardiologie…" required /></div>
                <div><x-input-label value="Code (auto si vide)" /><x-text-input name="code" class="mt-1 w-full uppercase font-mono" placeholder="URG" maxlength="20" /></div>
                <div><x-input-label value="Type *" /><select name="type" class="mt-1 w-full rounded-md border-slate-300 text-sm" required>@foreach($types as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div><x-input-label value="Capacité (patients) *" /><x-text-input name="capacite" type="number" min="1" value="10" class="mt-1 w-full" required /></div>
                <div><x-input-label value="Étage / localisation" /><x-text-input name="etage" class="mt-1 w-full" /></div>
                <div><x-input-label value="Couleur" /><select name="couleur" class="mt-1 w-full rounded-md border-slate-300 text-sm">@foreach(['blue', 'red', 'emerald', 'amber', 'violet', 'cyan', 'rose', 'indigo', 'teal', 'orange'] as $c)<option value="{{ $c }}">{{ ucfirst($c) }}</option>@endforeach</select></div>
                <div class="sm:col-span-2"><x-input-label value="Description" /><x-text-input name="description" class="mt-1 w-full" /></div>
            </div>
            <div class="flex justify-end gap-3"><button type="button" x-on:click="$dispatch('close')" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold">Annuler</button><button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-bold text-white">Créer le bloc</button></div>
        </form>
    </x-modal>
</x-app-layout>
