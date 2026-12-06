<x-app-layout title="Validation de la paie" header="Validation de la paie">
    @php $devise = config('gesthos.devise'); $fmt = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp
    <x-page-header title="Validation de la paie" subtitle="Le comptable génère les salaires et vous les envoie. Ajoutez primes et retenues, choisissez la date de disponibilité de chaque salaire, puis validez.">
        <a href="{{ route('admin.salaires.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Grille salariale</a>
        <a href="{{ route('admin.avances.index') }}" class="rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-violet-700">Avances sur salaire @if($avancesEnAttente)<span class="ml-1 rounded-full bg-white/25 px-1.5">{{ $avancesEnAttente }}</span>@endif</a>
    </x-page-header>

    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Mois</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3 text-right">Employés</th><th class="px-5 py-3 text-right">Net total</th><th class="px-5 py-3">Soumise</th><th class="px-5 py-3">Validée</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($periodes as $p)
                        <tr class="hover:bg-slate-50 {{ $p->statut === 'soumise' ? 'bg-amber-50/60' : '' }}">
                            <td class="px-5 py-3 font-bold text-slate-900">{{ $p->libelle() }}</td>
                            <td class="px-5 py-3"><x-badge :color="$p->statutColor()" size="xs" dot>{{ $p->statutLabel() }}</x-badge></td>
                            <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $p->bulletins_count }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-semibold tabular-nums">{{ $fmt($p->bulletins_sum_net_a_payer) }} {{ $devise }}</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $p->soumise_at?->format('d/m/Y H:i') ?? '—' }}@if($p->soumisePar)<span class="block">{{ $p->soumisePar->name }}</span>@endif</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $p->validee_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('admin.paie.show', $p) }}" class="rounded-lg {{ $p->statut === 'soumise' ? 'bg-amber-500 text-white hover:bg-amber-600' : 'border border-slate-200 text-slate-700 hover:bg-slate-50' }} px-3 py-1.5 text-xs font-bold">{{ $p->statut === 'soumise' ? 'Valider' : 'Ouvrir' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">Aucune paie pour l'instant : le comptable génère les salaires depuis son espace.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($periodes->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $periodes->links() }}</div>@endif
    </x-card>
</x-app-layout>
