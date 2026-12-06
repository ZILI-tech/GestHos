<x-app-layout title="Dossiers" header="Tous les dossiers">
    <x-page-header title="Dossiers patients" subtitle="Recherche par code d'accès ou nom, filtre par statut. L'ouverture d'un dossier exige le code d'accès ou le PIN du patient." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input name="search" value="{{ request('search') }}" placeholder="Code ou nom du patient" autocomplete="off" class="rounded-lg border-slate-300 text-sm w-64">
            <select name="statut" class="rounded-lg border-slate-300 text-sm">
                <option value="">Tous les statuts</option>
                @foreach(\App\Enums\StatutDossier::cases() as $s)<option value="{{ $s->value }}" @selected(request('statut') === $s->value)>{{ $s->label() }}</option>@endforeach
            </select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
            @if(request()->hasAny(['search', 'statut']))<a href="{{ route('secretariat.dossiers.index') }}" class="text-sm text-slate-500 hover:underline">Réinitialiser</a>@endif
        </form>
        @include('dossiers._table', ['dossiers' => $dossiers, 'route' => 'secretariat.dossiers.show', 'masquer' => ! auth()->user()->isSuperAdmin()])
    </x-card>
</x-app-layout>
