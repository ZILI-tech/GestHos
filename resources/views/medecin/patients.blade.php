<x-app-layout title="Mes patients" header="Mes patients">
    <x-page-header title="Mes patients" subtitle="Tous les dossiers dont vous êtes ou avez été le médecin traitant." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <select name="statut" class="rounded-lg border-slate-300 text-sm">
                <option value="">Tous les statuts</option>
                @foreach(\App\Enums\StatutDossier::cases() as $s)<option value="{{ $s->value }}" @selected(request('statut') === $s->value)>{{ $s->label() }}</option>@endforeach
            </select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        @include('dossiers._table', ['dossiers' => $dossiers, 'route' => 'medecin.dossiers.show'])
    </x-card>
</x-app-layout>
