<x-app-layout :title="'Reçu '.$paiement->numero_recu" :header="'Reçu '.$paiement->numero_recu">
    @php $devise = config('gesthos.devise'); $f = $paiement->facture; @endphp
    <div class="mx-auto max-w-md">
        <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-card print:shadow-none">
            <div class="bg-slate-900 px-6 py-5 text-white">
                <span class="mb-3 inline-flex rounded-xl bg-white px-3 py-1.5"><img src="{{ asset('images/gesthos-logo.png') }}" alt="GestHos" class="h-8 w-auto"></span>
                <p class="text-xs font-bold uppercase tracking-widest text-slate-400">{{ config('gesthos.etablissement') }}</p>
                <h2 class="mt-1 text-xl font-extrabold">Reçu de paiement</h2>
                <p class="font-mono text-sm text-slate-300">{{ $paiement->numero_recu }}</p>
            </div>
            <div class="px-6 py-6 text-sm">
                <dl class="space-y-2">
                    <div class="flex justify-between"><dt class="text-slate-500">Date</dt><dd class="font-semibold">{{ $paiement->created_at->format('d/m/Y à H:i:s') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ $f->estComptoir() ? 'Client' : 'Patient' }}</dt><dd class="font-semibold">{{ $f->nomClient() }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">{{ $f->estComptoir() ? 'Vente au comptoir' : 'Dossier' }}</dt><dd class="font-mono">{{ $f->reference() }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Facture</dt><dd class="font-mono">{{ $f->numero }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Mode</dt><dd>{{ $paiement->modeLabel() }}@if($paiement->reference) · {{ $paiement->reference }}@endif</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Caissier</dt><dd>{{ $paiement->caissier?->name }}</dd></div>
                </dl>
                <div class="mt-6 rounded-2xl bg-emerald-50 p-5 text-center">
                    <p class="text-xs font-bold uppercase tracking-widest text-emerald-700">Montant reçu</p>
                    <p class="mt-1 text-3xl font-extrabold text-emerald-800 tabular-nums">{{ number_format($paiement->montant, 0, ',', ' ') }} {{ $devise }}</p>
                </div>
                <dl class="mt-6 space-y-1.5 border-t border-slate-100 pt-4 text-xs text-slate-600">
                    @php
                        // Situation au moment du paiement (la facture peut s'enrichir de nouveaux actes ensuite)
                        $ev = \App\Models\FactureEvenement::where('paiement_id', $paiement->id)->first();
                        $sTotal = $ev ? (float) $ev->total_apres : (float) $f->total;
                        $sPart = $ev ? (float) $ev->part_assurance_apres : (float) $f->part_assurance;
                        $sPaye = $ev ? (float) $ev->paye_apres : (float) $f->montant_paye;
                        $sReste = $ev ? (float) $ev->reste_du_apres : $f->resteDu();
                    @endphp
                    <div class="flex justify-between"><dt>Total facture</dt><dd>{{ number_format($sTotal, 0, ',', ' ') }}</dd></div>
                    <div class="flex justify-between gap-2"><dt>Part assurance ({{ $f->assuranceLibelle() }})</dt><dd>{{ number_format($sPart, 0, ',', ' ') }}</dd></div>
                    <div class="flex justify-between"><dt>Reste à charge</dt><dd>{{ number_format($sTotal - $sPart, 0, ',', ' ') }}</dd></div>
                    <div class="flex justify-between"><dt>Total payé à ce jour</dt><dd>{{ number_format($sPaye, 0, ',', ' ') }}</dd></div>
                    <div class="flex justify-between font-bold text-slate-800"><dt>Reste dû</dt><dd>{{ number_format($sReste, 0, ',', ' ') }} {{ $devise }}</dd></div>
                    @if($sReste <= 0.009)<div class="mt-2 rounded-lg bg-emerald-50 py-1.5 text-center text-sm font-extrabold uppercase tracking-widest text-emerald-700">Facture soldée</div>@endif
                    @if($ev && (float) $f->total > $sTotal + 0.009)<p class="mt-2 text-[11px] text-slate-400">Situation au {{ $paiement->created_at->format('d/m/Y à H:i') }}. De nouveaux actes ont été ajoutés depuis à la facture {{ $f->numero }}.</p>@endif
                </dl>
                <div class="mt-6 grid grid-cols-2 gap-5 border-t border-slate-100 pt-4">
                    <x-signature :document="$paiement" role="caissier" />
                    <x-signature :document="$paiement" role="patient" />
                </div>
                <p class="mt-6 text-center text-[11px] text-slate-400">Merci de conserver ce reçu. Document horodaté par le serveur GestHos.</p>
            </div>
        </div>
        <div class="mt-6 flex justify-center gap-3 print:hidden">
            <button onclick="window.print()" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-slate-800">Imprimer le reçu</button>
            <a href="{{ route('caisse.factures.show', $f) }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Retour à la facture</a>
            <a href="{{ route('caisse.dashboard') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Ma caisse</a>
        </div>
    </div>
</x-app-layout>
