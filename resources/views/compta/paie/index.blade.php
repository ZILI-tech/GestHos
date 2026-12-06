<x-app-layout title="Paie mensuelle" header="Paie mensuelle — comptabilité">
    @php $devise = config('gesthos.devise'); $fmt = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp
    <x-page-header title="Paie mensuelle" subtitle="Générez les salaires du mois (grille du directeur + primes de garde − avances), transmettez-les au directeur, puis annoncez-les à la date qu'il a fixée.">
        <a href="{{ route('compta.personnel.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Personnel & salaires</a>
        <a href="{{ route('compta.avances.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Avances sur salaire</a>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-card title="Générer les salaires" subtitle="Recalcul possible tant que la paie n'est pas transmise" accent="brand">
            <form method="POST" action="{{ route('compta.paie.store') }}" class="space-y-3">
                @csrf
                <div>
                    <x-input-label value="Mois de paie" />
                    <input type="month" name="mois" value="{{ old('mois', $moisSuggere->format('Y-m')) }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                </div>
                <ul class="space-y-1 rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                    <li>• Salaire de base : grille salariale du directeur</li>
                    <li>• Prime de garde : jours de garde pointés × prime par jour</li>
                    <li>• Avances accordées : défalquées automatiquement</li>
                </ul>
                <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-brand-700">Générer les salaires</button>
            </form>
        </x-card>

        <x-card title="Paies" :padding="false" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Mois</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3 text-right">Employés</th><th class="px-5 py-3 text-right">Net total</th><th class="px-5 py-3 text-right">À annoncer</th><th class="px-5 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($periodes as $p)
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-bold text-slate-900">{{ $p->libelle() }}@if($p->statut === 'brouillon' && $p->commentaire)<span class="block text-[11px] font-semibold text-amber-700">Renvoyée par le directeur</span>@endif</td>
                                <td class="px-5 py-3"><x-badge :color="$p->statutColor()" size="xs" dot>{{ $p->statutLabel() }}</x-badge></td>
                                <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $p->bulletins_count }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-semibold tabular-nums">{{ $fmt($p->bulletins_sum_net_a_payer) }} {{ $devise }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $p->estValidee() ? $p->a_annoncer_count : '—' }}</td>
                                <td class="px-5 py-3 text-right"><a href="{{ route('compta.paie.show', $p) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50">Ouvrir</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500">Aucune paie générée.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($periodes->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $periodes->links() }}</div>@endif
        </x-card>
    </div>
</x-app-layout>
