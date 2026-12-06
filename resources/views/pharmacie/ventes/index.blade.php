<x-app-layout title="Ventes au comptoir" header="Pharmacie — ventes au comptoir">
    @php $devise = config('gesthos.devise'); @endphp
    <x-page-header title="Ventes au comptoir" subtitle="Médicaments vendus sans ordonnance : préparés ici, encaissés à la caisse, puis remis au client.">
        <a href="{{ route('pharmacie.ventes.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-brand-600 to-accent-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:opacity-95">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
            Nouvelle vente
        </a>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat label="Payées, à remettre" :value="$stats['a_remettre']" color="emerald" :href="route('pharmacie.ventes.index', ['statut' => 'payee'])" hint="Le client attend ses médicaments" />
        <x-stat label="En attente de paiement" :value="$stats['a_payer']" color="amber" :href="route('pharmacie.ventes.index', ['statut' => 'a_payer'])" hint="Le client doit passer à la caisse" />
        <x-stat label="Ventes encaissées aujourd'hui" :value="number_format($stats['jour'], 0, ',', ' ').' '.$devise" color="cyan" :hint="$stats['nb_jour'].' vente(s)'" />
    </div>

    <x-card :padding="false">
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-100 px-5 py-4">
            <input name="search" value="{{ request('search') }}" placeholder="N° de vente, client ou téléphone" class="w-full rounded-lg border-slate-300 text-sm sm:w-72">
            <select name="statut" class="rounded-lg border-slate-300 text-sm"><option value="">Tous statuts</option>@foreach(\App\Models\VenteComptoir::STATUTS as $k => $v)<option value="{{ $k }}" @selected(request('statut') === $k)>{{ $v['label'] }}</option>@endforeach</select>
            <button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-bold text-white">Filtrer</button>
        </form>
        @if($ventes->isEmpty())
            <div class="p-5"><x-empty title="Aucune vente au comptoir" text="« Nouvelle vente » : choisissez les médicaments, le client règle à la caisse puis revient les chercher." /></div>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach($ventes as $v)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('pharmacie.ventes.show', $v) }}" class="font-semibold text-slate-900 hover:text-brand-600">{{ $v->client_nom }}</a>
                            <span class="ml-2 font-mono text-xs text-slate-400">{{ $v->numero }}</span>
                            <p class="text-xs text-slate-500">{{ $v->created_at->format('d/m/Y H:i') }} · {{ $v->pharmacien?->name ?? '—' }}@if($v->facture) · facture {{ $v->facture->numero }}@endif</p>
                        </div>
                        <span class="text-sm font-bold tabular-nums text-slate-800">{{ number_format((float) $v->total, 0, ',', ' ') }} {{ $devise }}</span>
                        <x-badge :color="$v->statutColor()" dot>{{ $v->statutLabel() }}</x-badge>
                        <a href="{{ route('pharmacie.ventes.show', $v) }}" class="rounded-lg {{ $v->statut === 'payee' ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'border border-slate-200 text-slate-700 hover:bg-slate-50' }} px-3 py-1.5 text-xs font-bold">{{ $v->statut === 'payee' ? 'Remettre' : 'Ouvrir' }}</a>
                    </li>
                @endforeach
            </ul>
            @if($ventes->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $ventes->links() }}</div>@endif
        @endif
    </x-card>
</x-app-layout>
