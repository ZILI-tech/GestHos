<x-app-layout title="Grille salariale" header="Grille salariale & assistant IA">
    @php $devise = config('gesthos.devise'); $fmt = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp
    <x-page-header title="Grille salariale" subtitle="Vous seul fixez le salaire de chaque employé. Chaque modification est horodatée et apparaît aussitôt chez le comptable (lecture seule).">
        <a href="{{ route('admin.paie.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Validation de la paie</a>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Employés" :value="$stats['employes']" color="brand" />
        <x-stat label="Masse salariale de base / mois" :value="$fmt($stats['masse']).' '.$devise" color="emerald" hint="Employés inclus dans la paie" />
        <x-stat label="Salaires à définir" :value="$stats['sans_salaire']" :color="$stats['sans_salaire'] ? 'amber' : 'slate'" hint="Inclus dans la paie mais sans salaire fixé" />
        <x-stat label="Dernière modification" :value="$stats['derniere_modif']?->updated_at?->format('d/m/Y') ?? '—'" color="violet" :hint="$stats['derniere_modif'] ? $stats['derniere_modif']->updated_at->format('H:i:s').' · '.($stats['derniere_modif']->modifiePar?->name ?? '') : null" />
    </div>

    <div class="mt-6 flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.salaires.index') }}" class="rounded-full border px-3 py-1 text-xs font-semibold {{ ! request('role') ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">Tous</a>
        @foreach($roles as $r)<a href="{{ route('admin.salaires.index', ['role' => $r->value]) }}" class="rounded-full border px-3 py-1 text-xs font-semibold {{ request('role') === $r->value ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">{{ $r->label() }}</a>@endforeach
        <form method="GET" class="ml-auto flex gap-2"><input type="hidden" name="role" value="{{ request('role') }}"><input name="search" value="{{ request('search') }}" placeholder="Rechercher un employé" class="w-56 rounded-lg border-slate-300 text-sm"><button class="rounded-lg bg-slate-900 px-3 py-2 text-xs font-bold text-white">OK</button></form>
    </div>

    <div class="mt-4 grid gap-6 2xl:grid-cols-4">
        <x-card :padding="false" class="2xl:col-span-3">
            @include('paie._grille', ['modifiable' => true])
        </x-card>
        <x-card title="Journal des modifications" subtitle="Horodatage serveur, conservé définitivement" :padding="false">
            <ul class="max-h-[40rem] divide-y divide-slate-100 overflow-y-auto">
                @forelse($historique as $h)
                    <li class="px-5 py-3 text-xs">
                        <p class="font-semibold text-slate-800">{{ $h->user?->name }} @if($h->source === 'ia')<x-badge color="violet" size="xs">IA</x-badge>@endif</p>
                        <ul class="mt-0.5 text-slate-600">@foreach($h->lignes() as $l)<li>{{ $l }}</li>@endforeach</ul>
                        <p class="mt-0.5 text-slate-400">{{ $h->created_at->format('d/m/Y H:i:s') }} · {{ $h->auteur?->name }}</p>
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-xs text-slate-500">Aucune modification pour l'instant.</li>
                @endforelse
            </ul>
        </x-card>
    </div>
</x-app-layout>
