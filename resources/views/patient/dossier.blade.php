<x-app-layout :title="'Dossier '.$dossier->code_acces" :header="'Dossier '.$dossier->code_acces">
    <x-page-header :title="'Dossier '.$dossier->code_acces" :subtitle="'Ouvert le '.$dossier->created_at->format('d/m/Y à H:i').($dossier->bloc ? ' · '.$dossier->bloc->nom : '').($dossier->medecin ? ' · Dr '.$dossier->medecin->name : '')">
        <x-badge :color="$dossier->statut->color()" size="md" dot>{{ $dossier->statut->label() }}</x-badge>
        <a href="{{ route('patient.dossiers.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Mes dossiers</a>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if($dossier->compte_rendu || $dossier->consignes_sortie || $dossier->prochain_rdv)
                <x-card title="Compte-rendu de sortie" accent="emerald">
                    @if($dossier->prochain_rdv)
                        <div class="mb-4 flex items-center gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"/></svg>
                            <span><strong>Prochain rendez-vous :</strong> {{ $dossier->prochain_rdv->translatedFormat('l d F Y à H:i') }}</span>
                        </div>
                    @endif
                    @if($dossier->compte_rendu)<div class="text-sm text-slate-700 whitespace-pre-line">{{ $dossier->compte_rendu }}</div>@endif
                    @if($dossier->consignes_sortie)
                        <div class="mt-4 rounded-xl border border-slate-100 bg-slate-50 p-4">
                            <p class="text-xs font-bold uppercase text-slate-500">Consignes</p>
                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-line">{{ $dossier->consignes_sortie }}</p>
                        </div>
                    @endif
                </x-card>
            @endif

            <x-card title="Ordonnances">
                @forelse($dossier->ordonnances as $ord)
                    <div class="mb-4 rounded-xl border border-slate-100 p-4 last:mb-0">
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-bold text-slate-800">Ordonnance #{{ $ord->id }} · {{ $ord->created_at->format('d/m/Y') }}@if($ord->medecin) · Dr {{ $ord->medecin->name }}@endif</p>
                            <x-badge :color="$ord->statutColor()">{{ $ord->statutLabel() }}</x-badge>
                        </div>
                        <ul class="mt-3 space-y-1.5 text-sm">
                            @foreach($ord->lignes as $l)
                                <li class="flex justify-between gap-3"><span>{{ $l->medicament->libelle() }}@if($l->posologie) — <span class="text-slate-500">{{ $l->posologie }}</span>@endif @if($l->duree) ({{ $l->duree }})@endif</span><span class="font-semibold tabular-nums">× {{ $l->quantite }}</span></li>
                            @endforeach
                        </ul>
                        @if($ord->notes)<p class="mt-2 text-xs text-slate-500">{{ $ord->notes }}</p>@endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Aucune ordonnance.</p>
                @endforelse
            </x-card>

            <x-card title="Examens et comptes-rendus">
                @forelse($dossier->examens as $ex)
                    <div class="mb-4 rounded-xl border border-slate-100 p-4 last:mb-0">
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-bold text-slate-800">{{ $ex->libelle }} <span class="font-normal text-slate-500">· {{ $ex->typeLabel() }}</span></p>
                            <x-badge :color="$ex->statutColor()">{{ $ex->statutLabel() }}</x-badge>
                        </div>
                        @if($ex->statut === 'publiee')
                            <p class="mt-2 text-sm text-slate-700 whitespace-pre-line">{{ $ex->resultat }}</p>
                            @if($ex->interpretation)<p class="mt-2 text-xs text-slate-500"><strong>Interprétation :</strong> {{ $ex->interpretation }}</p>@endif
                            @if($ex->fichier_path)<a href="{{ Storage::url($ex->fichier_path) }}" target="_blank" class="mt-2 inline-block text-xs font-semibold text-brand-600 hover:underline">Télécharger le document</a>@endif
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Aucun examen demandé.</p>
                @endforelse
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Symptômes déclarés">
                <ul class="space-y-3">
                    @foreach($dossier->symptomes as $s)
                        <li class="text-sm"><p class="text-slate-800">{{ $s->description }}</p><p class="text-xs text-slate-400">{{ $s->created_at->format('d/m/Y H:i') }} · {{ $s->gravite->label() }}</p></li>
                    @endforeach
                </ul>
            </x-card>

            @if($dossier->facture)
                <x-card title="Facturation">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Facture</dt><dd class="font-mono">{{ $dossier->facture->numero }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Total</dt><dd class="font-semibold">{{ number_format($dossier->facture->total, 0, ',', ' ') }} {{ config('gesthos.devise') }}</dd></div>
                        <div class="flex justify-between gap-2"><dt class="text-slate-500">Prise en charge assurance</dt><dd class="text-right">{{ number_format($dossier->facture->part_assurance, 0, ',', ' ') }} <span class="block text-xs text-slate-400">{{ $dossier->facture->assuranceLibelle() }}</span></dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">À votre charge</dt><dd class="font-bold">{{ number_format($dossier->facture->reste_a_charge, 0, ',', ' ') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Payé</dt><dd class="text-emerald-700">{{ number_format($dossier->facture->montant_paye, 0, ',', ' ') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Reste à payer</dt><dd class="font-bold {{ $dossier->facture->resteDu() > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ number_format($dossier->facture->resteDu(), 0, ',', ' ') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Statut</dt><dd><x-badge :color="$dossier->facture->statutColor()">{{ $dossier->facture->statutLabel() }}</x-badge></dd></div>
                        <div class="h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full {{ $dossier->facture->estSoldee() ? 'bg-emerald-500' : 'bg-amber-500' }}" style="width: {{ $dossier->facture->pourcentagePaye() }}%"></div></div>
                    </dl>
                </x-card>
            @endif

            <x-card title="Historique" :padding="false">
                <ul class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                    @foreach($dossier->journal as $j)
                        <li class="px-5 py-2.5 text-xs">
                            <p class="text-slate-700">{{ $j->description }}</p>
                            <p class="text-slate-400">{{ $j->created_at->format('d/m/Y H:i') }}</p>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>
    </div>
</x-app-layout>
