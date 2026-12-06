<x-app-layout title="Journal d'activité" header="Journal d'activité immuable">
    <x-page-header title="Journal d'activité" subtitle="Chaque événement est horodaté par le serveur et ne peut être ni modifié ni supprimé. Filtrable par bloc, famille d'action, date et texte." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input name="search" value="{{ request('search') }}" placeholder="Patient, médecin, description" class="w-64 rounded-lg border-slate-300 text-sm">
            <select name="bloc_id" class="rounded-lg border-slate-300 text-sm"><option value="">Tous les blocs</option>@foreach($blocs as $b)<option value="{{ $b->id }}" @selected(request('bloc_id') == $b->id)>{{ $b->nom }}</option>@endforeach</select>
            <select name="action" class="rounded-lg border-slate-300 text-sm"><option value="">Toutes les actions</option>@foreach($familles as $f)<option value="{{ $f }}" @selected(request('action') === $f)>{{ ucfirst($f) }}</option>@endforeach</select>
            <input type="date" name="date" value="{{ request('date') }}" class="rounded-lg border-slate-300 text-sm">
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
            @if(request()->hasAny(['search', 'bloc_id', 'action', 'date']))<a href="{{ route('admin.journal') }}" class="text-sm text-slate-500 hover:underline">Réinitialiser</a>@endif
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Horodatage</th><th class="px-5 py-3">Bloc</th><th class="px-5 py-3">Action</th><th class="px-5 py-3">Description</th><th class="px-5 py-3">Patient</th><th class="px-5 py-3">Médecin</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3">Acteur</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($entrees as $j)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-2.5 font-mono text-xs text-slate-500 whitespace-nowrap">{{ $j->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="px-5 py-2.5 text-xs">{{ $j->bloc?->nom ?? '—' }}</td>
                            <td class="px-5 py-2.5"><x-badge :color="$j->color()" size="xs">{{ $j->action }}</x-badge></td>
                            <td class="px-5 py-2.5 text-slate-700">{{ $j->description }}@if($j->dossier) <a href="{{ route('admin.dossiers.show', $j->dossier) }}" class="text-xs text-brand-600 hover:underline">{{ $j->dossier->code_acces }}</a>@endif</td>
                            <td class="px-5 py-2.5 text-xs">{{ $j->patient_nom ?? '—' }}</td>
                            <td class="px-5 py-2.5 text-xs">{{ $j->medecin_nom ?? '—' }}</td>
                            <td class="px-5 py-2.5 text-xs">{{ $j->statut_patient ? \App\Enums\StatutDossier::tryFrom($j->statut_patient)?->label() : '—' }}</td>
                            <td class="px-5 py-2.5 text-xs text-slate-500">{{ $j->user?->name ?? 'Système' }}@if($j->ip) <span class="text-slate-300">· {{ $j->ip }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Aucun événement.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($entrees->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $entrees->links() }}</div>@endif
    </x-card>
</x-app-layout>
