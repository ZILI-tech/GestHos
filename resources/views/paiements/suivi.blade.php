<x-app-layout title="Suivi des paiements patients" header="Suivi des paiements patients">
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $routeFacture = $espace === 'compta' ? 'compta.factures.show' : 'caisse.factures.show';
        $routeIci = $espace === 'compta' ? 'compta.suivi' : 'caisse.suivi';
    @endphp
    <x-page-header title="Suivi des paiements patients" subtitle="Pour chaque patient : montant à payer (après assurance), payé, reste et solde." />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="À payer par les patients" :value="$fmt($totaux->a_payer ?? 0).' '.$devise" color="brand" :hint="($totaux->nb ?? 0).' facture(s)'" />
        <x-stat label="Payé" :value="$fmt($totaux->paye ?? 0).' '.$devise" color="emerald" />
        <x-stat label="Reste à encaisser" :value="$fmt($totaux->reste ?? 0).' '.$devise" color="amber" />
        <x-stat label="Factures soldées" :value="($totaux->nb_soldees ?? 0).' / '.($totaux->nb ?? 0)" color="violet" />
    </div>

    <x-card class="mt-6" :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <div class="flex gap-1 rounded-xl border border-slate-200 bg-white p-1">
                @foreach(['non_soldes' => 'Non soldés', 'soldes' => 'Soldés', 'tous' => 'Tous'] as $k => $l)
                    <button name="etat" value="{{ $k }}" class="rounded-lg px-3 py-1.5 text-xs font-bold {{ $filtre === $k ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">{{ $l }}</button>
                @endforeach
            </div>
            <input name="search" value="{{ request('search') }}" placeholder="Patient, téléphone ou n° de facture" class="w-72 rounded-lg border-slate-300 text-sm" autocomplete="off">
            <button name="etat" value="{{ $filtre }}" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Rechercher</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Patient</th>
                        <th class="px-5 py-3 text-right">Factures</th>
                        <th class="px-5 py-3 text-right">Total facturé</th>
                        <th class="px-5 py-3 text-right">Part assurance</th>
                        <th class="px-5 py-3 text-right">À payer</th>
                        <th class="px-5 py-3 text-right">Payé</th>
                        <th class="px-5 py-3 text-right">Reste</th>
                        <th class="px-5 py-3">État</th>
                    </tr>
                </thead>
                @forelse($patients as $p)
                    @php $solde = (float) $p->reste <= 0.009; $liste = $factures[$p->patient_id] ?? collect(); @endphp
                    <tbody x-data="{ open: false }" class="border-b border-slate-100">
                        <tr class="cursor-pointer hover:bg-slate-50" @click="open = !open">
                            <td class="px-5 py-3"><span class="font-semibold text-slate-900">{{ $p->patient_nom }}</span>@if($p->patient_telephone)<span class="block text-xs text-slate-400">{{ $p->patient_telephone }}</span>@endif</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $p->nb_factures }} <span class="text-slate-400" x-text="open ? '▴' : '▾'">▾</span></td>
                            <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $fmt($p->total_facture) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums text-slate-500">{{ $fmt($p->part_assurance) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-semibold tabular-nums">{{ $fmt($p->a_payer) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums text-emerald-700">{{ $fmt($p->paye) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-extrabold tabular-nums {{ $solde ? 'text-emerald-700' : 'text-amber-700' }}">{{ $fmt(max(0, $p->reste)) }}</td>
                            <td class="px-5 py-3">@if($solde)<x-badge color="emerald" size="xs" dot>Soldé</x-badge>@elseif((float) $p->paye > 0)<x-badge color="orange" size="xs" dot>Partiel</x-badge>@else<x-badge color="amber" size="xs" dot>Non payé</x-badge>@endif</td>
                        </tr>
                        <tr x-show="open" x-cloak class="bg-slate-50/60">
                            <td colspan="8" class="px-5 py-3">
                                <table class="min-w-full text-xs">
                                    <thead class="text-left text-slate-500"><tr><th class="py-1 pr-4">Facture</th><th class="py-1 pr-4">Émise</th><th class="py-1 pr-4">Assurance</th><th class="py-1 pr-4 text-right">À payer</th><th class="py-1 pr-4 text-right">Payé</th><th class="py-1 pr-4 text-right">Reste</th><th class="py-1 pr-4">Paiements</th><th class="py-1">État</th></tr></thead>
                                    <tbody>
                                        @foreach($liste as $f)
                                            <tr class="border-t border-slate-200">
                                                <td class="py-1.5 pr-4"><a href="{{ route($routeFacture, $f) }}" class="font-mono font-semibold text-brand-600 hover:underline">{{ $f->numero }}</a></td>
                                                <td class="py-1.5 pr-4 text-slate-500">{{ $f->emise_at?->format('d/m/Y') }}</td>
                                                <td class="py-1.5 pr-4 text-slate-500">{{ $f->assuranceLibelle() }}</td>
                                                <td class="whitespace-nowrap py-1.5 pr-4 text-right tabular-nums">{{ $fmt($f->reste_a_charge) }}</td>
                                                <td class="whitespace-nowrap py-1.5 pr-4 text-right tabular-nums text-emerald-700">{{ $fmt($f->montant_paye) }}</td>
                                                <td class="whitespace-nowrap py-1.5 pr-4 text-right font-bold tabular-nums">{{ $fmt($f->resteDu()) }}</td>
                                                <td class="py-1.5 pr-4 text-slate-500">{{ $f->paiements->map(fn ($pa) => $pa->created_at->format('d/m').' : '.$fmt($pa->montant).' ('.$pa->modeLabel().')')->implode(' · ') ?: '—' }}</td>
                                                <td class="py-1.5"><x-badge :color="$f->statutColor()" size="xs">{{ $f->statutLabel() }}</x-badge></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody><tr><td colspan="8" class="px-5 py-10 text-center text-slate-500">{{ $filtre === 'non_soldes' ? 'Tous les patients sont soldés.' : 'Aucun paiement à suivre.' }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
        @if($patients->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $patients->links() }}</div>@endif
    </x-card>
</x-app-layout>
