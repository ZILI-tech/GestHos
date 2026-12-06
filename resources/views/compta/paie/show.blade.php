<x-app-layout :title="'Paie '.$periode->libelle()" :header="'Paie '.$periode->deMois()">
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $validee = $periode->estValidee();
        $annoncables = $periode->bulletins->filter->estAnnoncable()->pluck('id')->values();
    @endphp
    <x-page-header :title="'Paie '.$periode->deMois()" :subtitle="'Générée le '.($periode->generee_at?->format('d/m/Y à H:i') ?? '—').' par '.($periode->generePar?->name ?? '—').($periode->validee_at ? ' · validée par le directeur le '.$periode->validee_at->format('d/m/Y à H:i') : '')">
        <x-badge :color="$periode->statutColor()" size="md" dot>{{ $periode->statutLabel() }}</x-badge>
        @if($periode->statut === 'brouillon')
            <form method="POST" action="{{ route('compta.paie.recalculer', $periode) }}">@csrf<button class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Recalculer</button></form>
            <form method="POST" action="{{ route('compta.paie.soumettre', $periode) }}" onsubmit="return confirm('Transmettre les salaires {{ $periode->deMois() }} au directeur pour validation ?')">@csrf<button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-bold text-white hover:bg-brand-700">Soumettre au directeur</button></form>
        @endif
        <a href="{{ route('compta.paie.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Toutes les paies</a>
    </x-page-header>

    @if($sansSalaire->isNotEmpty())
        <div class="mb-4 rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-700 shadow-card"><strong>Non inclus (salaire pas encore fixé par le directeur) :</strong> {{ $sansSalaire->pluck('name')->implode(', ') }}. Ils seront ajoutés au prochain recalcul dès que le directeur aura fixé leur salaire.</div>
    @endif
    @if($periode->statut === 'brouillon' && $periode->commentaire)
        <div class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"><strong>Renvoyée par le directeur :</strong> {{ $periode->commentaire }}</div>
    @elseif($periode->statut === 'soumise')
        <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Transmise au directeur le {{ $periode->soumise_at?->format('d/m/Y à H:i') }}. Il ajoute primes et retenues et fixe la date de chaque salaire ; vous serez notifié dès la validation.</div>
    @elseif($validee)
        <div class="mb-6 rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">Paie validée. Le bouton « Annoncer » de chaque employé devient cliquable le jour où son salaire est prêt (date fixée par le directeur). L'employé est alors notifié sur sa page.</div>
    @endif

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Employés" :value="$periode->bulletins->count()" color="brand" />
        <x-stat label="Net total" :value="$fmt($periode->bulletins->sum('net_a_payer')).' '.$devise" color="emerald" />
        <x-stat label="Primes de garde" :value="$fmt($periode->bulletins->sum('prime_garde'))" color="cyan" :hint="$periode->bulletins->sum('jours_garde').' jour(s) de garde'" />
        <x-stat label="Annoncés" :value="$periode->bulletins->where('statut', 'annonce')->count().' / '.$periode->bulletins->count()" color="violet" :hint="$validee ? $annoncables->count().' annonçable(s) aujourd\'hui' : null" />
    </div>

    <div x-data="{ selection: [], annoncables: @js($annoncables), get tous() { return this.annoncables.length > 0 && this.selection.length === this.annoncables.length; }, basculer() { this.selection = this.tous ? [] : [...this.annoncables]; } }">
        @if($validee)
            <form id="annonce-lot" method="POST" action="{{ route('compta.paie.annoncer', $periode) }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-card">
                @csrf
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                    <input type="checkbox" :checked="tous" @change="basculer()" :disabled="annoncables.length === 0" class="rounded border-slate-300 text-emerald-600"> Tout cocher (<span x-text="annoncables.length"></span> prêt(s) aujourd'hui)
                </label>
                <div>
                    <label class="text-xs font-bold text-slate-600">Mode de versement</label>
                    <select name="mode_versement" class="mt-1 block rounded-lg border-slate-300 text-sm">
                        <option value="">Selon le dossier de chaque employé</option>
                        @foreach($modes as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
                <button :disabled="selection.length === 0" class="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40">Annoncer la sélection (<span x-text="selection.length">0</span>)</button>
            </form>
        @endif

        <x-card :padding="false">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                        <tr>
                            @if($validee)<th class="w-10 px-4 py-3"></th>@endif
                            <th class="px-4 py-3">Employé</th>
                            <th class="px-3 py-3 text-right">Base</th>
                            <th class="px-3 py-3 text-right">Prime de garde</th>
                            <th class="px-3 py-3 text-right">Prime</th>
                            <th class="px-3 py-3 text-right">Retenue</th>
                            <th class="px-3 py-3 text-right">Avances</th>
                            <th class="px-3 py-3 text-right">Net à payer</th>
                            <th class="px-3 py-3">Prêt le</th>
                            <th class="px-3 py-3 text-right">{{ $validee ? 'Annonce' : 'Statut' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($periode->bulletins as $b)
                            @php $pret = $b->estAnnoncable(); @endphp
                            <tr class="align-top hover:bg-slate-50/60">
                                @if($validee)
                                    <td class="px-4 py-3">@if($pret)<input type="checkbox" form="annonce-lot" name="bulletins[]" value="{{ $b->id }}" x-model.number="selection" class="rounded border-slate-300 text-emerald-600">@else<input type="checkbox" disabled class="rounded border-slate-200 bg-slate-100">@endif</td>
                                @endif
                                <td class="px-4 py-3"><p class="font-semibold text-slate-900">{{ $b->user->name }}</p><p class="text-xs text-slate-500">{{ $b->fonctionLibelle() }} · {{ $b->modeVersementLibelle() }}</p>@if((float) $b->salaire_base <= 0)<x-badge color="amber" size="xs">salaire non fixé par le directeur</x-badge>@endif</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($b->salaire_base) }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($b->prime_garde) }}<span class="block text-[11px] text-slate-400">{{ $b->jours_garde }} garde(s) × {{ $fmt($b->prime_garde_unitaire) }}</span><span class="block text-[11px] text-slate-400">pointées {{ $b->gardes_pointees }} · ≥ minimum {{ $b->gardes_validees }}</span></td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($b->prime) }}@if($b->prime_motif)<span class="block text-[11px] text-slate-400">{{ $b->prime_motif }}</span>@endif</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($b->retenue) }}@if($b->retenue_motif)<span class="block text-[11px] text-slate-400">{{ $b->retenue_motif }}</span>@endif</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($b->avances) }}@foreach($b->avancesRetenues as $a)<span class="block text-[11px] text-slate-400">{{ $a->numero }}</span>@endforeach</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-extrabold tabular-nums {{ (float) $b->net_a_payer < 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ $fmt($b->net_a_payer) }}</td>
                                <td class="px-3 py-3 text-sm">{{ $b->date_disponibilite?->format('d/m/Y') ?? '—' }}</td>
                                <td class="px-3 py-3 text-right">
                                    @if($b->estAnnonce())
                                        <x-badge color="emerald" size="xs" dot>Annoncé</x-badge>
                                        <span class="block text-[11px] text-slate-400">{{ $b->annonce_at?->format('d/m H:i') }}</span>
                                        <a href="{{ route('paie.bulletins.show', $b) }}" target="_blank" class="text-[11px] font-semibold text-brand-600 hover:underline">Bulletin</a>
                                    @elseif($validee)
                                        <button form="annonce-{{ $b->id }}" @disabled(! $pret)
                                                title="{{ $pret ? 'Annoncer à '.$b->user->name.' que son salaire est '.($b->mode_versement === 'especes' ? 'prêt' : 'viré') : 'Cliquable à partir du '.$b->date_disponibilite?->format('d/m/Y') }}"
                                                class="rounded-lg px-3 py-1.5 text-xs font-bold {{ $pret ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'cursor-not-allowed bg-slate-100 text-slate-400' }}">Annoncer</button>
                                        @unless($pret)<span class="block text-[11px] text-slate-400">dès le {{ $b->date_disponibilite?->format('d/m') }}</span>@endunless
                                    @else
                                        <x-badge :color="$b->statutColor()" size="xs">{{ $b->statutLabel() }}</x-badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-slate-50 text-sm font-bold">
                        <tr>
                            @if($validee)<td></td>@endif
                            <td class="px-4 py-3">Total</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($periode->bulletins->sum('salaire_base')) }}</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($periode->bulletins->sum('prime_garde')) }}</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($periode->bulletins->sum('prime')) }}</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($periode->bulletins->sum('retenue')) }}</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($periode->bulletins->sum('avances')) }}</td>
                            <td class="whitespace-nowrap px-3 py-3 text-right tabular-nums">{{ $fmt($periode->bulletins->sum('net_a_payer')) }} {{ $devise }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-card>
    </div>

    {{-- Un formulaire par employé pour le bouton « Annoncer » individuel --}}
    @if($validee)
        @foreach($periode->bulletins->filter->estAnnoncable() as $b)
            <form id="annonce-{{ $b->id }}" method="POST" action="{{ route('compta.paie.annoncer', $periode) }}" class="hidden">@csrf<input type="hidden" name="bulletins[]" value="{{ $b->id }}"></form>
        @endforeach
    @endif
</x-app-layout>
