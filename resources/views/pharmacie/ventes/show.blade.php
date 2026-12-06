<x-app-layout :title="'Vente '.$vente->numero" :header="'Vente au comptoir '.$vente->numero.' — '.$vente->client_nom">
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $f = $vente->facture;
    @endphp
    <x-page-header :title="'Vente '.$vente->numero" :subtitle="$vente->client_nom.($vente->client_telephone ? ' · '.$vente->client_telephone : '').' · préparée le '.$vente->created_at->format('d/m/Y à H:i').' par '.($vente->pharmacien?->name ?? '—')">
        <x-badge :color="$vente->statutColor()" size="md" dot>{{ $vente->statutLabel() }}</x-badge>
        <a href="{{ route('pharmacie.ventes.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Toutes les ventes</a>
    </x-page-header>

    @error('vente')<p class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">{{ $message }}</p>@enderror

    {{-- Où en est la vente : préparée → payée à la caisse → remise au client --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        @foreach([
            ['Préparée', 'Médicaments sortis du stock', $vente->created_at, true],
            ['Payée à la caisse', $f ? 'Facture '.$f->numero : '—', $vente->payee_at, in_array($vente->statut, ['payee', 'remise'], true)],
            ['Remise au client', $vente->remisePar ? 'par '.$vente->remisePar->name : 'Après paiement', $vente->remise_at, $vente->statut === 'remise'],
        ] as [$titre, $detail, $date, $fait])
            <div class="flex items-center gap-3 rounded-2xl border {{ $fait ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-white' }} p-4">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $fait ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-400' }}">
                    @if($fait)<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>@else{{ $loop->iteration }}@endif
                </span>
                <div class="min-w-0"><p class="text-sm font-bold {{ $fait ? 'text-slate-900' : 'text-slate-500' }}">{{ $titre }}</p>
                    <p class="truncate text-xs text-slate-500">{{ $detail }}@if($fait && $date) · {{ $date->format('d/m H:i') }}@endif</p></div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Médicaments" :padding="false" accent="accent">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Médicament</th><th class="px-5 py-3 text-right">Qté</th><th class="px-5 py-3 text-right">P.U.</th><th class="px-5 py-3 text-right">Montant</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($f?->lignes ?? [] as $l)
                                <tr><td class="px-5 py-3 font-semibold">{{ $l->libelle }}</td><td class="px-5 py-3 text-right tabular-nums">{{ $l->quantite }}</td><td class="px-5 py-3 text-right tabular-nums">{{ $fmt($l->prix_unitaire) }}</td><td class="px-5 py-3 text-right font-bold tabular-nums">{{ $fmt($l->montant) }}</td></tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-slate-50"><tr><td colspan="3" class="px-5 py-3 text-right font-bold">Total</td><td class="px-5 py-3 text-right text-lg font-extrabold tabular-nums">{{ $fmt($vente->total) }} {{ $devise }}</td></tr></tfoot>
                    </table>
                </div>
            </x-card>

            @if($vente->mouvements->isNotEmpty())
                <x-card title="Traçabilité du stock" subtitle="Lots prélevés (FEFO) et, en cas d'annulation, retours dans les mêmes lots." :padding="false">
                    <ul class="divide-y divide-slate-100">
                        @foreach($vente->mouvements as $m)
                            <li class="flex items-center gap-3 px-5 py-2.5 text-sm"><x-badge :color="$m->typeColor()" size="xs">{{ $m->typeLabel() }}</x-badge><span class="text-xs text-slate-400">{{ $m->created_at->format('d/m H:i') }}</span>
                                <span class="min-w-0 flex-1 truncate">{{ $m->medicament?->nom_molecule }} — lot {{ $m->lot?->numero_lot ?? '—' }}</span>
                                <span class="font-mono font-bold {{ $m->type_mouvement === 'retour' ? 'text-emerald-600' : 'text-red-600' }}">{{ $m->sign() }}{{ abs($m->quantite) }}</span></li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>

        <div class="space-y-6">
            @if($vente->statut === 'payee')
                <x-card title="Remettre les médicaments" accent="emerald">
                    <p class="text-sm text-slate-600">{{ $vente->client_nom }} a réglé la vente à la caisse. Remettez-lui ses médicaments avec les conseils d'usage.</p>
                    <form method="POST" action="{{ route('pharmacie.ventes.remettre', $vente) }}" class="mt-3">@csrf
                        <button class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Médicaments remis au client</button></form>
                </x-card>
            @elseif($vente->statut === 'a_payer')
                <x-card title="En attente du paiement" accent="amber">
                    <p class="text-sm text-slate-600">Le client règle <strong>{{ $fmt($vente->total) }} {{ $devise }}</strong> à la caisse (facture <span class="font-mono">{{ $f?->numero }}</span>). Vous serez prévenu dès le paiement.</p>
                    @if($vente->estAnnulable())
                        <form method="POST" action="{{ route('pharmacie.ventes.annuler', $vente) }}" class="mt-4 space-y-2 border-t border-slate-100 pt-3" onsubmit="return confirm('Annuler cette vente ? Les médicaments reviennent en stock et la facture est annulée.')">@csrf
                            <x-text-input name="motif" class="w-full text-sm" placeholder="Motif (client parti, erreur…)" />
                            <button class="w-full rounded-xl border border-rose-200 bg-white px-4 py-2 text-sm font-bold text-rose-700 hover:bg-rose-50">Annuler la vente</button>
                        </form>
                    @endif
                </x-card>
            @elseif($vente->statut === 'annulee')
                <x-card title="Vente annulée"><p class="text-sm text-slate-600">Le {{ $vente->annulee_at?->format('d/m/Y à H:i') }} par {{ $vente->annuleePar?->name ?? '—' }}@if($vente->motif_annulation) — {{ $vente->motif_annulation }}@endif. Les médicaments sont revenus en stock.</p></x-card>
            @endif

            <x-card title="Client">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Nom</dt><dd class="text-right font-semibold">{{ $vente->client_nom }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Téléphone</dt><dd class="text-right">{{ $vente->client_telephone ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Facture</dt><dd class="text-right font-mono">{{ $f?->numero ?? '—' }}@if($f) <x-badge :color="$f->statutColor()" size="xs">{{ $f->statutLabel() }}</x-badge>@endif</dd></div>
                    @foreach($f?->paiements ?? [] as $p)
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Reçu {{ $p->numero_recu }}</dt><dd class="text-right">{{ $fmt($p->montant) }} · {{ $p->modeLabel() }}<span class="block text-[11px] text-slate-400">{{ $p->created_at->format('d/m H:i') }} · {{ $p->caissier?->name }}</span></dd></div>
                    @endforeach
                </dl>
                @if($vente->allergies)<div class="mt-3 rounded-lg bg-rose-50 p-2 text-xs text-rose-800"><strong>Allergies déclarées :</strong> {{ $vente->allergies }}</div>@endif
                @if($vente->alertes_allergie)<div class="mt-2 rounded-lg border border-rose-200 p-2 text-xs text-rose-800"><strong>Achat maintenu malgré l'alerte :</strong> {{ implode(' ', $vente->alertes_allergie) }}</div>@endif
            </x-card>
        </div>
    </div>
</x-app-layout>
