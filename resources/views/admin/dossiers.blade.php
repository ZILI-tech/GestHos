<x-app-layout title="Dossiers patients" header="Dossiers patients — supervision">
    <x-page-header title="Dossiers patients" subtitle="Réception de tous les dossiers, rattachés au bloc et au médecin traitant." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input name="search" value="{{ request('search') }}" placeholder="Code ou nom" class="w-56 rounded-lg border-slate-300 text-sm">
            <select name="statut" class="rounded-lg border-slate-300 text-sm"><option value="">Tous statuts</option>@foreach(\App\Enums\StatutDossier::cases() as $s)<option value="{{ $s->value }}" @selected(request('statut') === $s->value)>{{ $s->label() }}</option>@endforeach</select>
            <select name="bloc_id" class="rounded-lg border-slate-300 text-sm"><option value="">Tous blocs</option>@foreach($blocs as $b)<option value="{{ $b->id }}" @selected(request('bloc_id') == $b->id)>{{ $b->nom }}</option>@endforeach</select>
            <select name="medecin_id" class="rounded-lg border-slate-300 text-sm"><option value="">Tous médecins</option>@foreach($medecins as $m)<option value="{{ $m->id }}" @selected(request('medecin_id') == $m->id)>Dr {{ $m->name }}</option>@endforeach</select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        @include('dossiers._table', ['dossiers' => $dossiers, 'route' => 'admin.dossiers.show'])
    </x-card>
</x-app-layout>
