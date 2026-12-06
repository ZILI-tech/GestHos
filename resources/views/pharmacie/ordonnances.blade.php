<x-app-layout title="Ordonnances" header="Ordonnances">
    <x-page-header title="Ordonnances" subtitle="Réception des prescriptions médicales avec identité et code du patient." />
    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <select name="statut" class="rounded-lg border-slate-300 text-sm">
                <option value="">En attente & partielles</option>
                @foreach(\App\Models\Ordonnance::STATUTS as $k => $v)<option value="{{ $k }}" @selected(request('statut') === $k)>{{ $v['label'] }}</option>@endforeach
            </select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">#</th><th class="px-5 py-3">Patient</th><th class="px-5 py-3">Médecin</th><th class="px-5 py-3">Lignes</th><th class="px-5 py-3 text-right">Prix total ({{ config('gesthos.devise') }})</th><th class="px-5 py-3">Statut</th><th class="px-5 py-3">Date</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($ordonnances as $o)
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono text-xs">{{ $o->id }}</td>
                            <td class="px-5 py-3"><span class="font-medium">{{ $o->dossier->patient->name }}</span> <span class="font-mono text-xs text-slate-400">{{ $o->dossier->code_acces }}</span></td>
                            <td class="px-5 py-3">Dr {{ $o->medecin?->name }}</td>
                            <td class="px-5 py-3">{{ $o->lignes->count() }}</td>
                            <td class="px-5 py-3 text-right font-semibold tabular-nums">{{ number_format($o->montantPrescrit(), 0, ',', ' ') }}</td>
                            <td class="px-5 py-3"><x-badge :color="$o->statutColor()" size="xs">{{ $o->statutLabel() }}</x-badge></td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $o->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-5 py-3 text-right"><a href="{{ route('pharmacie.ordonnances.show', $o) }}" class="font-semibold text-brand-600 hover:underline">Ouvrir</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-8 text-center text-slate-500">Aucune ordonnance.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($ordonnances->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $ordonnances->links() }}</div>@endif
    </x-card>
</x-app-layout>
