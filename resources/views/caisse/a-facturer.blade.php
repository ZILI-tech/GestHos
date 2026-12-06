<x-app-layout title="Dossiers à facturer" header="Dossiers à facturer">
    <x-page-header title="Dossiers à facturer" subtitle="Consolidation automatique : consultation, médicaments délivrés, examens réalisés, nuitées. Un dossier déjà facturé revient ici dès qu'un nouvel acte est ajouté : l'acte s'ajoute à sa facture (une seule facture par dossier)." />
    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Patient</th><th class="px-5 py-3">Bloc / médecin</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3">Assurance</th><th class="px-5 py-3 text-center">Ordonnances</th><th class="px-5 py-3 text-center">Examens</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($dossiers as $d)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3"><span class="font-semibold">{{ $d->patient->name }}</span> <span class="font-mono text-xs text-slate-400">{{ $d->code_acces }}</span>@if($d->gravite())<span class="ml-1"><x-badge :color="$d->gravite()->color()" size="xs" dot>{{ $d->gravite()->label() }}</x-badge></span>@endif</td>
                            <td class="px-5 py-3 text-slate-600">{{ $d->bloc?->nom }}@if($d->medecin) · Dr {{ $d->medecin->name }}@endif</td>
                            @php $dejaFacture = $d->factures->isNotEmpty(); @endphp
                            <td class="px-5 py-3"><x-badge :color="$d->statut->color()" size="xs">{{ $d->statut->label() }}</x-badge>
                                @if($dejaFacture && $d->a_facturer_depuis)<span class="mt-1 block text-[11px] font-semibold text-amber-700">Nouveaux actes depuis le {{ $d->a_facturer_depuis->format('d/m à H:i') }}</span><span class="block text-[11px] text-slate-400">Facture {{ $d->factures->first()->numero }} · {{ $d->factures->first()->statutLabel() }}</span>@endif</td>
                            <td class="px-5 py-3 text-xs">{{ $d->patient->assuranceResume() ?? '—' }}</td>
                            <td class="px-5 py-3 text-center tabular-nums">{{ $d->ordonnances->count() }}</td>
                            <td class="px-5 py-3 text-center tabular-nums">{{ $d->examens->count() }}</td>
                            <td class="px-5 py-3 text-right"><form method="POST" action="{{ route('caisse.facturer', $d) }}">@csrf<button class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-brand-700">{{ $dejaFacture && $d->a_facturer_depuis ? 'Ajouter les nouveaux actes' : 'Générer'.($d->statut === \App\Enums\StatutDossier::EnCours ? ' (provisoire)' : '') }}</button></form></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">Aucun dossier à facturer.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($dossiers->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $dossiers->links() }}</div>@endif
    </x-card>
</x-app-layout>
