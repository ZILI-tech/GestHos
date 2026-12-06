<x-app-layout title="Demandes d'examens" header="Toutes les demandes">
    <x-page-header title="Demandes d'examens" subtitle="Historique complet des analyses et examens d'imagerie." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <select name="statut" class="rounded-lg border-slate-300 text-sm"><option value="">Tous statuts</option>@foreach(\App\Models\DemandeExamen::STATUTS as $k => $v)<option value="{{ $k }}" @selected(request('statut') === $k)>{{ $v['label'] }}</option>@endforeach</select>
            <select name="type" class="rounded-lg border-slate-300 text-sm"><option value="">Tous types</option>@foreach(\App\Models\DemandeExamen::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Examen</th><th class="px-5 py-3">Patient</th><th class="px-5 py-3">Prescripteur</th><th class="px-5 py-3">Priorité</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3">Demandé</th><th class="px-5 py-3">Publié</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($demandes as $ex)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3"><span class="font-medium">{{ $ex->libelle }}</span><p class="text-xs text-slate-500">{{ $ex->typeLabel() }}</p></td>
                            <td class="px-5 py-3">{{ $ex->dossier->patient->name }} <span class="font-mono text-xs text-slate-400">{{ $ex->dossier->code_acces }}</span></td>
                            <td class="px-5 py-3">Dr {{ $ex->medecin?->name }}</td>
                            <td class="px-5 py-3">@if($ex->estUrgente())<x-badge color="red" size="xs">Urgent</x-badge>@else<span class="text-xs text-slate-500">Normale</span>@endif</td>
                            <td class="px-5 py-3"><x-badge :color="$ex->statutColor()" size="xs">{{ $ex->statutLabel() }}</x-badge></td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $ex->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $ex->publiee_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('labo.demandes.show', $ex) }}" class="font-semibold text-brand-600 hover:underline">Ouvrir</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Aucune demande.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($demandes->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $demandes->links() }}</div>@endif
    </x-card>
</x-app-layout>
