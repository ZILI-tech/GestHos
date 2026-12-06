@props(['dossiers', 'route', 'masquer' => false])
<div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-slate-100 text-sm">
        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
            <tr><th class="px-5 py-3">Code</th><th class="px-5 py-3">Patient</th><th class="px-5 py-3">Gravité</th><th class="px-5 py-3">Bloc</th><th class="px-5 py-3">Médecin</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3">Créé</th><th class="px-5 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse($dossiers as $d)
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3 font-mono text-xs font-semibold">{{ ($masquer ?? false) ? $d->codeMasque() : $d->code_acces }}</td>
                    <td class="px-5 py-3 font-medium text-slate-900">{{ $d->patient->name }}</td>
                    <td class="px-5 py-3">@if($d->gravite())<x-badge :color="$d->gravite()->color()" size="xs">{{ $d->gravite()->label() }}</x-badge>@else —@endif</td>
                    <td class="px-5 py-3">{{ $d->bloc?->nom ?? '—' }}</td>
                    <td class="px-5 py-3">{{ $d->medecin ? 'Dr '.$d->medecin->name : '—' }}</td>
                    <td class="px-5 py-3"><x-badge :color="$d->statut->color()" size="xs" dot>{{ $d->statut->label() }}</x-badge></td>
                    <td class="px-5 py-3 text-xs text-slate-500">{{ $d->created_at->format('d/m/Y H:i') }}</td>
                    <td class="px-5 py-3 text-right"><a href="{{ route($route, $d) }}" class="font-semibold text-brand-600 hover:underline">Ouvrir</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Aucun dossier.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($dossiers->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $dossiers->links() }}</div>@endif
