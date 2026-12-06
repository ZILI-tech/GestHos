<x-app-layout title="Factures" header="Factures">
    <x-page-header title="Factures" subtitle="Recherche par numéro ou patient, filtre par statut." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input name="search" value="{{ request('search') }}" placeholder="N° facture ou patient" class="w-64 rounded-lg border-slate-300 text-sm">
            <select name="statut" class="rounded-lg border-slate-300 text-sm"><option value="">Tous statuts</option>@foreach(\App\Models\Facture::STATUTS as $k => $v)<option value="{{ $k }}" @selected(request('statut') === $k)>{{ $v['label'] }}</option>@endforeach</select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">N°</th><th class="px-5 py-3">Patient</th><th class="px-5 py-3">Émise</th><th class="px-5 py-3 text-right">Total</th><th class="px-5 py-3 text-right">Assurance</th><th class="px-5 py-3 text-right">À payer</th><th class="px-5 py-3 text-right">Payé</th><th class="px-5 py-3 text-right">Reste dû</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($factures as $f)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono text-xs font-semibold">{{ $f->numero }}</td>
                            <td class="px-5 py-3">{{ $f->nomClient() }}@if($f->estComptoir()) <x-badge color="teal" size="xs">Comptoir</x-badge>@endif</td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $f->emise_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ number_format($f->total, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3 text-right tabular-nums text-slate-500" title="{{ $f->assuranceLibelle() }}">{{ number_format($f->part_assurance, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ number_format($f->reste_a_charge, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3 text-right tabular-nums text-emerald-700">{{ number_format($f->montant_paye, 0, ',', ' ') }}</td>
                            <td class="px-5 py-3 text-right font-bold tabular-nums">{{ number_format($f->resteDu(), 0, ',', ' ') }}</td>
                            <td class="px-5 py-3"><x-badge :color="$f->statutColor()" size="xs" dot>{{ $f->statutLabel() }}</x-badge></td>
                            <td class="px-5 py-3 text-right"><a href="{{ route(request()->routeIs('compta.*') ? 'compta.factures.show' : 'caisse.factures.show', $f) }}" class="font-semibold text-brand-600 hover:underline">Ouvrir</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="px-5 py-8 text-center text-slate-500">Aucune facture.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($factures->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $factures->links() }}</div>@endif
    </x-card>
</x-app-layout>
