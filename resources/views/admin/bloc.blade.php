<x-app-layout :title="$bloc->nom" :header="'Bloc — '.$bloc->nom">
    <x-page-header :title="$bloc->nom" :subtitle="($types[$bloc->type] ?? $bloc->type).' · code '.$bloc->code.' · capacité '.$bloc->capacite.' · '.$bloc->occupation().' patient(s) présent(s) · '.$bloc->medecinsActifs().'/'.$bloc->medecins()->count().' médecin(s) en garde'">
        <x-badge :color="$bloc->actif ? 'emerald' : 'slate'" size="md" dot>{{ $bloc->actif ? 'Actif' : 'Désactivé' }}</x-badge>
        <a href="{{ route('admin.personnel.index', ['bloc_id' => $bloc->id]) }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Personnel du bloc</a>
        <a href="{{ route('admin.blocs.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tous les blocs</a>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Patients présents" :padding="false" accent="brand">
                <ul class="divide-y divide-slate-100">
                    @forelse($bloc->dossiersOccupants as $d)
                        <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm"><div><a href="{{ route('admin.dossiers.show', $d) }}" class="font-semibold hover:text-brand-600">{{ $d->patient->name }}</a> <span class="font-mono text-xs text-slate-400">{{ $d->code_acces }}</span><p class="text-xs text-slate-500">{{ $d->medecin ? 'Dr '.$d->medecin->name : 'En attente de prise en charge' }}</p></div><x-badge :color="$d->statut->color()" size="xs">{{ $d->statut->label() }}</x-badge></li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">Aucun patient présent dans ce bloc.</li>
                    @endforelse
                </ul>
            </x-card>

            <x-card title="Personnel affecté" :padding="false">
                <ul class="divide-y divide-slate-100">
                    @forelse($bloc->users as $u)
                        <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm"><div><p class="font-semibold">{{ $u->name }}</p><p class="text-xs text-slate-500">{{ $u->roleLabel() }} · {{ $u->email }} · <span class="font-mono">{{ $u->code_unique_acces }}</span></p></div><div class="flex items-center gap-2">@if($u->gardeEnCours())<x-badge color="emerald" size="xs" dot>En garde</x-badge>@endif @if(! $u->actif)<x-badge color="slate" size="xs">Désactivé</x-badge>@endif</div></li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">Aucun personnel affecté. <a href="{{ route('admin.personnel.index') }}" class="font-semibold text-brand-600 hover:underline">Créer un compte médecin</a> pour ce bloc.</li>
                    @endforelse
                </ul>
            </x-card>

            <x-card title="Lits" :subtitle="$bloc->lits->count().' lit(s) · '.$bloc->lits->where('statut', 'libre')->count().' libre(s)'">
                <div class="grid grid-cols-4 gap-2 sm:grid-cols-8">
                    @foreach($bloc->lits->sortBy('numero') as $lit)
                        <div class="rounded-lg border p-2 text-center text-xs bg-{{ $lit->statutColor() }}-50 border-{{ $lit->statutColor() }}-200" title="{{ $lit->statutLabel() }}"><span class="block font-bold text-{{ $lit->statutColor() }}-700">{{ $lit->numero }}</span><span class="block truncate text-[10px] text-slate-500">{{ $lit->dossier?->patient->name ?? $lit->statutLabel() }}</span></div>
                    @endforeach
                </div>
                <form method="POST" action="{{ route('admin.blocs.lits.store', $bloc) }}" class="mt-4 flex flex-wrap items-end gap-2 border-t border-slate-100 pt-4">
                    @csrf
                    <div><label class="text-xs font-bold text-slate-500">Préfixe</label><input name="prefixe" value="{{ $bloc->code }}-" class="mt-1 block w-24 rounded-lg border-slate-300 font-mono text-sm"></div>
                    <div><label class="text-xs font-bold text-slate-500">Nombre *</label><input name="nombre" type="number" min="1" max="60" value="4" class="mt-1 block w-20 rounded-lg border-slate-300 text-sm" required></div>
                    <div><label class="text-xs font-bold text-slate-500">Chambre</label><input name="chambre" class="mt-1 block w-24 rounded-lg border-slate-300 text-sm"></div>
                    <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Ajouter des lits</button>
                </form>
            </x-card>

            <x-card title="Journal du bloc" :padding="false">
                <ul class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                    @forelse($journal as $j)<li class="flex gap-3 px-5 py-2.5 text-xs"><span class="mt-1 h-2 w-2 flex-shrink-0 rounded-full bg-{{ $j->color() }}-500"></span><div><p class="text-slate-700">{{ $j->description }}</p><p class="text-slate-400">{{ $j->created_at->format('d/m/Y H:i:s') }}@if($j->user) · {{ $j->user->name }}@endif</p></div></li>@empty<li class="px-5 py-6 text-center text-sm text-slate-500">Aucun événement.</li>@endforelse
                </ul>
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Paramètres du bloc">
                <form method="POST" action="{{ route('admin.blocs.update', $bloc) }}" class="space-y-3">
                    @csrf @method('PATCH')
                    <div><x-input-label value="Nom *" /><x-text-input name="nom" :value="$bloc->nom" class="mt-1 w-full" required /></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><x-input-label value="Code *" /><x-text-input name="code" :value="$bloc->code" class="mt-1 w-full font-mono uppercase" required /></div>
                        <div><x-input-label value="Capacité *" /><x-text-input name="capacite" type="number" min="1" :value="$bloc->capacite" class="mt-1 w-full" required /></div>
                    </div>
                    <div><x-input-label value="Type *" /><select name="type" class="mt-1 w-full rounded-md border-slate-300 text-sm">@foreach($types as $k => $l)<option value="{{ $k }}" @selected($bloc->type === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><x-input-label value="Étage" /><x-text-input name="etage" :value="$bloc->etage" class="mt-1 w-full" /></div>
                        <div><x-input-label value="Couleur" /><select name="couleur" class="mt-1 w-full rounded-md border-slate-300 text-sm">@foreach(['blue', 'red', 'emerald', 'amber', 'violet', 'cyan', 'rose', 'indigo', 'teal', 'orange'] as $c)<option value="{{ $c }}" @selected($bloc->couleur === $c)>{{ ucfirst($c) }}</option>@endforeach</select></div>
                    </div>
                    <div><x-input-label value="Description" /><x-text-input name="description" :value="$bloc->description" class="mt-1 w-full" /></div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="actif" value="1" @checked($bloc->actif) class="rounded border-slate-300 text-brand-600"> Bloc actif (visible au triage)</label>
                    <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700">Enregistrer</button>
                </form>
                @if($bloc->actif)
                    <form method="POST" action="{{ route('admin.blocs.destroy', $bloc) }}" class="mt-3" onsubmit="return confirm('Désactiver ce bloc ? Il ne sera plus proposé au triage.')">@csrf @method('DELETE')<button class="w-full rounded-xl border border-rose-200 px-4 py-2 text-xs font-bold text-rose-600 hover:bg-rose-50">Désactiver le bloc</button></form>
                @endif
            </x-card>
        </div>
    </div>
</x-app-layout>
