<x-app-layout title="Comptabilité" header="Comptabilité — consolidation financière">
    @php $devise = config('gesthos.devise'); $max = max(1, $courbe->max('total')); @endphp
    <x-page-header title="Consolidation financière" :subtitle="'Période : du '.$debut->format('d/m/Y').' au '.$fin->format('d/m/Y').' · lecture seule'">
        <form method="GET" class="flex gap-1 rounded-xl border border-slate-200 bg-white p-1">
            @foreach(['jour' => 'Jour', 'semaine' => 'Semaine', 'mois' => 'Mois', 'annee' => 'Année'] as $k => $l)
                <button name="periode" value="{{ $k }}" class="rounded-lg px-3 py-1.5 text-xs font-bold {{ $periode === $k ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">{{ $l }}</button>
            @endforeach
        </form>
    </x-page-header>

    @include('partials.alertes-caisse')

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Recettes encaissées" :value="number_format($stats['recettes'], 0, ',', ' ').' '.$devise" color="emerald" :hint="$stats['nb_paiements'].' paiement(s)'" />
        <x-stat label="Chiffre facturé" :value="number_format($stats['facture_total'], 0, ',', ' ')" color="brand" :hint="$stats['nb_factures'].' facture(s)'" />
        <x-stat label="Part assurances (tiers-payant)" :value="number_format($stats['part_assurance'], 0, ',', ' ')" color="violet" hint="À recouvrer auprès des organismes" />
        <x-stat label="Impayés patients" :value="number_format($stats['impayes'], 0, ',', ' ')" color="red" :hint="$stats['nb_impayes'].' facture(s) en attente'" :href="route('compta.suivi')" />
    </div>

    {{-- Solde de chaque moyen de paiement --}}
    @php
        $iconesModes = [
            'especes' => 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0z',
            'mobile_money' => 'M10.5 1.5H8.25A2.25 2.25 0 006 3.75v16.5a2.25 2.25 0 002.25 2.25h7.5A2.25 2.25 0 0018 20.25V3.75a2.25 2.25 0 00-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3',
            'carte' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z',
            'cheque' => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
            'virement' => 'M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0012 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75z',
        ];
        $couleursModes = ['especes' => 'emerald', 'mobile_money' => 'amber', 'carte' => 'blue', 'cheque' => 'slate', 'virement' => 'violet'];
        $fondsModes = ['emerald' => 'bg-emerald-50 text-emerald-700', 'amber' => 'bg-amber-50 text-amber-700', 'blue' => 'bg-blue-50 text-blue-700', 'slate' => 'bg-slate-100 text-slate-700', 'violet' => 'bg-violet-50 text-violet-700'];
    @endphp
    <x-card class="mt-6" title="Solde par moyen de paiement" :subtitle="'Encaissements des patients − décaissements (salaires annoncés, avances versées) · du '.$debut->format('d/m/Y').' au '.$fin->format('d/m/Y')">
        <div class="grid gap-4 md:grid-cols-3">
            @foreach($tresorerie as $t)
                @php $c = $couleursModes[$t['mode']] ?? 'slate'; @endphp
                <div class="rounded-2xl border border-slate-200 p-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl {{ $fondsModes[$c] }}"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconesModes[$t['mode']] ?? $iconesModes['cheque'] }}"/></svg></span>
                        <div><p class="text-sm font-bold text-slate-900">{{ $t['libelle'] }}</p><p class="text-[11px] text-slate-500">{{ $t['nb_entrees'] }} encaissement(s) sur la période</p></div>
                    </div>
                    <p class="mt-3 text-[11px] font-bold uppercase tracking-wide text-slate-500">Solde de la période</p>
                    <p class="text-2xl font-extrabold tabular-nums {{ $t['solde'] < 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ number_format($t['solde'], 0, ',', ' ') }} <span class="text-sm font-semibold text-slate-500">{{ $devise }}</span></p>
                    <dl class="mt-2 space-y-1 text-xs">
                        <div class="flex justify-between"><dt class="text-slate-500">Encaissé</dt><dd class="font-semibold tabular-nums text-emerald-700">+ {{ number_format($t['entrees'], 0, ',', ' ') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Décaissé (salaires {{ number_format($t['salaires'], 0, ',', ' ') }} · avances {{ number_format($t['avances'], 0, ',', ' ') }})</dt><dd class="font-semibold tabular-nums text-rose-600">− {{ number_format($t['sorties'], 0, ',', ' ') }}</dd></div>
                        <div class="flex justify-between border-t border-slate-100 pt-1"><dt class="text-slate-500">Solde cumulé (depuis l'ouverture)</dt><dd class="font-bold tabular-nums {{ $t['solde_cumule'] < 0 ? 'text-rose-600' : 'text-slate-800' }}">{{ number_format($t['solde_cumule'], 0, ',', ' ') }}</dd></div>
                    </dl>
                </div>
            @endforeach
        </div>
        <p class="mt-4 text-xs text-slate-500">Le solde ne reprend que les mouvements enregistrés dans GestHos : encaissements des patients à la caisse, salaires annoncés (selon leur mode de versement) et avances versées. Les apports et dépôts bancaires externes n'y figurent pas.</p>
    </x-card>

    {{-- Paie : raccourcis --}}
    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Paie du mois" :value="$paie['periode'] ? $paie['periode']->statutLabel() : 'À générer'" color="brand" :hint="$paie['periode'] ? number_format((float) $paie['periode']->bulletins_sum_net_a_payer, 0, ',', ' ').' '.$devise.' · '.$paie['periode']->bulletins_count.' employé(s)' : 'Générez les salaires de '.now()->locale('fr')->translatedFormat('F Y')" :href="$paie['periode'] ? route('compta.paie.show', $paie['periode']) : route('compta.paie.index')" />
        <x-stat label="Salaires à annoncer aujourd'hui" :value="$paie['a_annoncer']" :color="$paie['a_annoncer'] ? 'emerald' : 'slate'" :href="route('compta.paie.index')" />
        <x-stat label="Avances chez le directeur" :value="$paie['avances_en_attente']" color="amber" :href="route('compta.avances.index')" />
        <x-stat label="Avances accordées à verser" :value="$paie['avances_a_verser']" color="violet" :href="route('compta.avances.index')" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <x-card title="Recettes des 14 derniers jours" class="xl:col-span-2">
            <div class="flex h-48 items-end gap-1.5">
                @foreach($courbe as $pt)
                    <div class="group relative flex flex-1 flex-col items-center justify-end">
                        <div class="w-full rounded-t-md bg-gradient-to-t from-brand-600 to-accent-500 transition group-hover:opacity-80" style="height: {{ max(2, $pt['total'] / $max * 100) }}%"></div>
                        <span class="absolute -top-6 hidden rounded bg-slate-900 px-1.5 py-0.5 text-[10px] text-white group-hover:block">{{ number_format($pt['total'], 0, ',', ' ') }}</span>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex justify-between text-[10px] text-slate-400"><span>{{ $courbe->first()['jour'] }}</span><span>{{ $courbe->last()['jour'] }}</span></div>
        </x-card>
        <x-card title="Répartition par mode de paiement">
            <ul class="space-y-3 text-sm">
                @forelse($parMode as $m)
                    @php $pct = $stats['recettes'] > 0 ? round($m->total / $stats['recettes'] * 100) : 0; @endphp
                    <li><div class="flex justify-between"><span>{{ \App\Models\Paiement::MODES[$m->mode] ?? $m->mode }} <span class="text-xs text-slate-400">({{ $m->nb }})</span></span><span class="font-bold tabular-nums">{{ number_format($m->total, 0, ',', ' ') }}</span></div><div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full bg-brand-600" style="width: {{ $pct }}%"></div></div></li>
                @empty
                    <li class="text-slate-500">Aucun paiement sur la période.</li>
                @endforelse
            </ul>
        </x-card>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <x-card title="Chiffre facturé par nature">
            <ul class="space-y-2 text-sm">
                @forelse($parType as $t)<li class="flex justify-between"><span>{{ \App\Models\FactureLigne::TYPES[$t->type] ?? $t->type }} <span class="text-xs text-slate-400">({{ $t->nb }})</span></span><span class="font-bold tabular-nums">{{ number_format($t->total, 0, ',', ' ') }}</span></li>@empty<li class="text-slate-500">Aucune ligne facturée.</li>@endforelse
            </ul>
        </x-card>
        <x-card title="Sessions de caisse" :subtitle="$sessionsOuvertes->count().' ouverte(s) · '.$ecarts.' écart(s) sur la période'" :padding="false" class="xl:col-span-2">
            <x-slot:actions><a href="{{ route('compta.sessions.index') }}" class="text-xs font-semibold text-brand-600 hover:underline">Toutes les sessions</a></x-slot:actions>
            <ul class="divide-y divide-slate-100">
                @foreach($sessionsOuvertes as $s)<li class="flex items-center justify-between px-5 py-2.5 text-sm"><span><x-badge color="emerald" size="xs" dot>Ouverte</x-badge> {{ $s->caissier->name }} · depuis {{ $s->ouverte_at->format('d/m H:i') }}</span><span class="font-bold tabular-nums">{{ number_format($s->total_encaisse, 0, ',', ' ') }}</span></li>@endforeach
                @foreach($dernieresSessions as $s)<li class="flex items-center justify-between px-5 py-2.5 text-sm"><span>{{ $s->caissier->name }} · {{ $s->fermee_at->format('d/m/Y H:i') }}</span><span class="tabular-nums">{{ number_format($s->total_encaisse, 0, ',', ' ') }} @if((float) $s->ecart != 0)<x-badge color="red" size="xs">écart {{ number_format($s->ecart, 0, ',', ' ') }}</x-badge>@else<x-badge color="emerald" size="xs">OK</x-badge>@endif</span></li>@endforeach
                @if($sessionsOuvertes->isEmpty() && $dernieresSessions->isEmpty())<li class="px-5 py-4 text-sm text-slate-500">Aucune session.</li>@endif
            </ul>
        </x-card>
    </div>
</x-app-layout>
