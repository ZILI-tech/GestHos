<x-app-layout title="Suivi des gardes" header="Suivi des gardes du personnel">
    <x-page-header title="Suivi des gardes" subtitle="Heures d'arrivée et de départ pointées par le personnel, tâches déclarées, cumul mensuel." />
    <div class="grid gap-6 xl:grid-cols-3">
        <x-card title="En garde actuellement" :subtitle="$enCours->count().' agent(s)'" :padding="false" accent="emerald">
            <ul class="divide-y divide-slate-100">
                @forelse($enCours as $g)
                    <li class="flex items-center justify-between px-5 py-3 text-sm"><div><p class="font-semibold">{{ $g->user->name }}</p><p class="text-xs text-slate-500">{{ $g->user->roleLabel() }}{{ $g->user->bloc ? ' · '.$g->user->bloc->nom : '' }}</p></div><div class="text-right"><p class="text-xs text-slate-500">depuis {{ $g->arrivee_at->format('H:i') }}</p><p class="font-bold tabular-nums">{{ $g->dureeHumaine() }}</p></div></li>
                @empty
                    <li class="px-5 py-6 text-center text-sm text-slate-500">Personne n'est pointé en garde.</li>
                @endforelse
            </ul>
        </x-card>
        <x-card title="Cumul du mois par agent" :padding="false" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Agent</th><th class="px-5 py-3">Rôle</th><th class="px-5 py-3 text-right">Gardes</th><th class="px-5 py-3 text-right">Heures</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($heuresParAgent as $h)
                            <tr><td class="px-5 py-3 font-semibold">{{ $h->user?->name }}</td><td class="px-5 py-3 text-slate-500">{{ $h->user?->roleLabel() }}</td><td class="px-5 py-3 text-right tabular-nums">{{ $h->n }}</td><td class="px-5 py-3 text-right font-bold tabular-nums">{{ sprintf('%dh%02d', intdiv((int) $h->minutes, 60), $h->minutes % 60) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-6 text-center text-slate-500">Aucune garde clôturée ce mois.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>
    <x-card title="Historique des gardes" class="mt-6" :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Agent</th><th class="px-5 py-3">Bloc</th><th class="px-5 py-3">Arrivée</th><th class="px-5 py-3">Départ</th><th class="px-5 py-3 text-right">Durée</th><th class="px-5 py-3">Tâches</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($historique as $g)
                        <tr class="hover:bg-slate-50"><td class="px-5 py-3 font-medium">{{ $g->user->name }} <span class="text-xs text-slate-400">{{ $g->user->roleLabel() }}</span></td><td class="px-5 py-3 text-slate-500">{{ $g->bloc?->nom ?? $g->user->bloc?->nom ?? '—' }}</td><td class="px-5 py-3 text-xs">{{ $g->arrivee_at->format('d/m/Y H:i') }}</td><td class="px-5 py-3 text-xs">{{ $g->depart_at?->format('d/m/Y H:i') }}</td><td class="px-5 py-3 text-right font-bold tabular-nums">{{ $g->dureeHumaine() }}</td><td class="px-5 py-3 text-xs text-slate-500">{{ $g->taches ?? '—' }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">Aucune garde.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($historique->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $historique->links() }}</div>@endif
    </x-card>
</x-app-layout>
