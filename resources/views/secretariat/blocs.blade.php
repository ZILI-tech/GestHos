<x-app-layout title="Cartographie des blocs" header="Cartographie synoptique des blocs">
    <x-page-header title="Cartographie des blocs" subtitle="Capacité, taux d'occupation, médecins en garde et état des lits, en temps réel." />
    <div class="grid gap-6 lg:grid-cols-2">
        @foreach($blocs as $b)
            @php $taux = $b->tauxOccupation(); $med = $b->medecinsActifs(); @endphp
            <x-card :title="$b->nom" :subtitle="($b->etage ? 'Étage '.$b->etage.' · ' : '').ucfirst(str_replace('_', ' ', $b->type)).' · code '.$b->code" :padding="false">
                <x-slot:actions>
                    <x-badge :color="$taux >= 90 ? 'red' : ($taux >= 60 ? 'amber' : 'emerald')" dot>{{ $taux }}% occupé</x-badge>
                </x-slot:actions>
                <div class="grid grid-cols-3 divide-x divide-slate-100 border-b border-slate-100 text-center">
                    <div class="p-4"><p class="text-2xl font-extrabold">{{ $b->occupation() }}<span class="text-sm font-normal text-slate-400">/{{ $b->capacite }}</span></p><p class="text-xs text-slate-500">patients présents</p></div>
                    <div class="p-4"><p class="text-2xl font-extrabold {{ $med ? 'text-emerald-600' : 'text-red-500' }}">{{ $med }}<span class="text-sm font-normal text-slate-400">/{{ $b->medecins->count() }}</span></p><p class="text-xs text-slate-500">médecins en garde</p></div>
                    <div class="p-4"><p class="text-2xl font-extrabold">{{ $b->lits->where('statut', 'libre')->count() }}<span class="text-sm font-normal text-slate-400">/{{ $b->lits->count() }}</span></p><p class="text-xs text-slate-500">lits libres</p></div>
                </div>
                <div class="p-5">
                    @if($b->medecins->isNotEmpty())
                        <p class="text-xs font-bold uppercase text-slate-500">Médecins affectés</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach($b->medecins as $m)
                                <x-badge :color="$m->gardeEnCours() ? 'emerald' : 'slate'" dot>Dr {{ $m->name }}</x-badge>
                            @endforeach
                        </div>
                    @endif
                    @if($b->lits->isNotEmpty())
                        <p class="mt-4 text-xs font-bold uppercase text-slate-500">Lits</p>
                        <div class="mt-2 grid grid-cols-4 gap-2 sm:grid-cols-6">
                            @foreach($b->lits->sortBy('numero') as $lit)
                                <div class="group relative rounded-lg border p-2 text-center text-xs bg-{{ $lit->statutColor() }}-50 border-{{ $lit->statutColor() }}-200" title="{{ $lit->statutLabel() }}{{ $lit->dossier ? ' — '.$lit->dossier->patient->name : '' }}">
                                    <span class="block font-bold text-{{ $lit->statutColor() }}-700">{{ $lit->numero }}</span>
                                    <span class="block truncate text-[10px] text-slate-500">{{ $lit->dossier?->patient->name ?? $lit->statutLabel() }}</span>
                                    @if($lit->statut !== 'occupe')
                                        <form method="POST" action="{{ route('secretariat.lits.update', $lit) }}" class="mt-1">@csrf @method('PATCH')
                                            <select name="statut" onchange="this.form.submit()" class="w-full rounded border-0 bg-transparent p-0 text-[10px] text-slate-500">
                                                <option value="">changer…</option>
                                                @foreach(['libre', 'desinfection', 'maintenance'] as $s)@if($s !== $lit->statut)<option value="{{ $s }}">{{ \App\Models\Lit::STATUTS[$s]['label'] }}</option>@endif @endforeach
                                            </select>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </x-card>
        @endforeach
    </div>
</x-app-layout>
