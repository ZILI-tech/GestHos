<x-app-layout title="Session de caisse" :header="'Session de caisse #'.$session->id">
    @php $devise = config('gesthos.devise'); $modes = $session->totauxParMode(); @endphp
    <x-page-header :title="'Session #'.$session->id.' — '.$session->caissier->name" :subtitle="'Ouverte le '.$session->ouverte_at->format('d/m/Y à H:i').($session->fermee_at ? ' · fermée le '.$session->fermee_at->format('d/m/Y à H:i') : '')">
        <x-badge :color="$session->estOuverte() ? 'emerald' : 'slate'" size="md" dot>{{ $session->estOuverte() ? 'Ouverte' : 'Fermée' }}</x-badge>
        <button onclick="window.print()" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 print:hidden">Imprimer</button>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Fond initial" :value="number_format($session->fond_initial, 0, ',', ' ')" color="slate" />
        <x-stat label="Total encaissé" :value="number_format($session->total_encaisse, 0, ',', ' ').' '.$devise" color="emerald" :hint="$session->paiements->count().' paiement(s)'" />
        <x-stat label="Espèces théoriques" :value="number_format($session->especesTheoriques(), 0, ',', ' ')" color="brand" hint="Fond + encaissements espèces" />
        <x-stat label="Écart de caisse" :value="$session->ecart === null ? '—' : number_format($session->ecart, 0, ',', ' ')" :color="$session->ecart === null ? 'slate' : ((float) $session->ecart == 0 ? 'emerald' : 'red')" :hint="$session->montant_compte !== null ? 'Compté : '.number_format($session->montant_compte, 0, ',', ' ') : 'Session non clôturée'" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <x-card title="Répartition par mode" class="xl:col-span-1">
            <ul class="space-y-2 text-sm">
                @forelse($modes as $mode => $t)<li class="flex justify-between"><span>{{ \App\Models\Paiement::MODES[$mode] ?? $mode }}</span><span class="font-bold tabular-nums">{{ number_format($t, 0, ',', ' ') }}</span></li>@empty<li class="text-slate-500">Aucun paiement.</li>@endforelse
            </ul>
            @if($session->notes)<p class="mt-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-600"><strong>Notes :</strong> {{ $session->notes }}</p>@endif
        </x-card>
        <x-card title="Paiements de la session" :padding="false" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Reçu</th><th class="px-5 py-3">Heure</th><th class="px-5 py-3">Patient</th><th class="px-5 py-3">Facture</th><th class="px-5 py-3">Mode</th><th class="px-5 py-3 text-right">Montant</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($session->paiements->sortByDesc('created_at') as $p)
                            <tr><td class="px-5 py-3 font-mono text-xs"><a href="{{ route('caisse.recus.show', $p) }}" class="hover:text-brand-600">{{ $p->numero_recu }}</a></td><td class="px-5 py-3 text-xs text-slate-500">{{ $p->created_at->format('H:i') }}</td><td class="px-5 py-3">{{ $p->facture->nomClient() }}</td><td class="px-5 py-3 font-mono text-xs">{{ $p->facture->numero }}</td><td class="px-5 py-3">{{ $p->modeLabel() }}</td><td class="px-5 py-3 text-right font-bold tabular-nums">{{ number_format($p->montant, 0, ',', ' ') }}</td></tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-6 text-center text-slate-500">Aucun paiement.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>
</x-app-layout>
