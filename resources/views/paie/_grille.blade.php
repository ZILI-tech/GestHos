{{--
    Grille salariale partagée : modifiable par le Directeur ($modifiable = true), lecture seule pour le comptable.
    Variables : $employes, $profils (id => ProfilSalarial), $joursGarde, $modifiable, $selection
--}}
@php
    use App\Models\ProfilSalarial;
    $devise = config('gesthos.devise');
    $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
@endphp
<div class="overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
            <tr>
                <th class="px-5 py-3">Employé</th>
                <th class="px-4 py-3">Qualification</th>
                <th class="px-4 py-3 text-right">Salaire de base</th>
                <th class="px-4 py-3 text-right">Prime / jour de garde</th>
                <th class="px-4 py-3 text-right">Gardes ce mois</th>
                <th class="px-4 py-3">Versement</th>
                <th class="px-4 py-3">Mis à jour</th>
                <th class="px-4 py-3"></th>
            </tr>
        </thead>
        @forelse($employes as $u)
            @php
                $p = $profils[$u->id];
                $defini = $p->exists && (float) $p->salaire_base > 0;
                $jours = (int) ($joursGarde[$u->id] ?? 0);
            @endphp
            <tbody x-data="{ ouvert: {{ $selection === $u->id ? 'true' : 'false' }} }" class="border-t border-slate-100 {{ $u->actif ? '' : 'opacity-60' }}" id="employe-{{ $u->id }}">
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-3">
                        <p class="font-semibold text-slate-900">{{ $u->name }}</p>
                        <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500"><x-badge :color="$u->roleEnum()?->color() ?? 'slate'" size="xs">{{ $u->roleLabel() }}</x-badge>@if($u->bloc){{ $u->bloc->nom }}@endif @if(! $u->actif)<x-badge color="slate" size="xs">désactivé</x-badge>@endif @if(! $p->inclus_paie)<x-badge color="gray" size="xs">hors paie</x-badge>@endif</p>
                    </td>
                    <td class="px-4 py-3 text-xs text-slate-600">
                        @if($p->exists)
                            <p>{{ $p->niveauLibelle() }} · {{ $p->statutLibelle() }}</p>
                            <p class="text-slate-400">{{ $p->annees_experience }} an(s) d'exp. · {{ $p->ancienneteAnnees() }} an(s) d'ancienneté{{ $p->responsabilite !== 'aucune' ? ' · '.$p->responsabiliteLibelle() : '' }}</p>
                        @else
                            <span class="text-slate-400">Non renseignée</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right">
                        @if($defini)<span class="font-extrabold tabular-nums text-slate-900">{{ $fmt($p->salaire_base) }}</span> <span class="text-xs text-slate-400">{{ $devise }}</span>
                        @elseif($p->inclus_paie)<x-badge color="amber" size="xs">À définir</x-badge>@else<span class="text-slate-400">—</span>@endif
                    </td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ (float) $p->prime_garde_unitaire > 0 ? $fmt($p->prime_garde_unitaire) : '—' }}</td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ $jours }} j @if($jours && (float) $p->prime_garde_unitaire > 0)<span class="block text-[11px] text-slate-400">= {{ $fmt($jours * (float) $p->prime_garde_unitaire) }}</span>@endif</td>
                    <td class="px-4 py-3 text-xs text-slate-600">{{ $p->exists ? $p->modeVersementLibelle() : '—' }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">@if($p->exists && $p->updated_at)<span title="{{ $p->updated_at->format('d/m/Y H:i:s') }}">{{ $p->updated_at->format('d/m/Y H:i') }}</span><span class="block text-slate-400">{{ \Illuminate\Support\Str::limit($p->modifiePar?->name, 18) }}</span>@else — @endif</td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex justify-end gap-2 text-xs">
                            @if($modifiable)
                                <button type="button" @click="ouvert = ! ouvert" class="whitespace-nowrap rounded-lg bg-slate-900 px-3 py-1.5 font-bold text-white hover:bg-slate-800" x-text="ouvert ? 'Fermer' : 'Modifier'">Modifier</button>
                            @else
                                @if($u->isStaff() && $u->actif)
                                    <button type="button" class="whitespace-nowrap rounded-lg bg-violet-600 px-3 py-1.5 font-bold text-white hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-40"
                                            @disabled(! $defini) title="{{ $defini ? 'Préparer une demande d\'avance sur salaire' : 'Salaire non encore fixé par le directeur' }}"
                                            @click="$dispatch('avance-employe', { id: {{ $u->id }}, nom: @js($u->name), fonction: @js($u->roleLabel()), salaire: {{ (float) $p->salaire_base }} })">Avance sur salaire</button>
                                @endif
                                <button type="button" @click="ouvert = ! ouvert" class="whitespace-nowrap rounded-lg border border-slate-200 px-3 py-1.5 font-semibold text-slate-700 hover:bg-slate-50">Détail</button>
                            @endif
                        </div>
                    </td>
                </tr>
                <tr x-show="ouvert" x-cloak>
                    <td colspan="8" class="bg-slate-50/70 px-5 py-5">
                        <div class="grid gap-5 xl:grid-cols-3">
                            <div class="xl:col-span-2">
                                @if($modifiable)
                                    @include('paie._formulaire-salaire', ['u' => $u, 'p' => $p])
                                @else
                                    <dl class="grid gap-3 text-sm sm:grid-cols-3">
                                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><dt class="text-xs font-bold uppercase text-slate-500">Niveau d'études</dt><dd class="mt-1">{{ $p->niveauLibelle() }}</dd></div>
                                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><dt class="text-xs font-bold uppercase text-slate-500">Statut</dt><dd class="mt-1">{{ $p->statutLibelle() }}</dd></div>
                                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><dt class="text-xs font-bold uppercase text-slate-500">Expérience / ancienneté</dt><dd class="mt-1">{{ $p->annees_experience }} an(s) / {{ $p->ancienneteAnnees() }} an(s)</dd></div>
                                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><dt class="text-xs font-bold uppercase text-slate-500">Responsabilités</dt><dd class="mt-1">{{ $p->responsabiliteLibelle() }}</dd></div>
                                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><dt class="text-xs font-bold uppercase text-slate-500">Temps de travail</dt><dd class="mt-1">{{ $p->temps_travail }} %</dd></div>
                                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><dt class="text-xs font-bold uppercase text-slate-500">Versement</dt><dd class="mt-1">{{ $p->modeVersementLibelle() }}@if($p->coordonnees_versement)<span class="block font-mono text-xs text-slate-500">{{ $p->coordonnees_versement }}</span>@endif</dd></div>
                                        <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200 sm:col-span-3"><dt class="text-xs font-bold uppercase text-slate-500">Diplômes</dt><dd class="mt-1 whitespace-pre-line">{{ $p->diplomes ?: '—' }}</dd></div>
                                    </dl>
                                    <p class="mt-3 text-xs text-slate-500">🔒 Lecture seule : seul le directeur peut modifier ce dossier. Ses modifications apparaissent ici immédiatement.</p>
                                @endif
                            </div>
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Historique horodaté</p>
                                <ul class="mt-2 space-y-2">
                                    @forelse($u->historiqueSalaire->take(8) as $h)
                                        <li class="rounded-xl bg-white p-3 text-xs ring-1 ring-slate-200">
                                            <p class="font-semibold text-slate-700">{{ $h->created_at->format('d/m/Y à H:i:s') }} · {{ $h->auteur?->name ?? '—' }}@if($h->source === 'ia') <x-badge color="violet" size="xs">suggestion IA</x-badge>@endif</p>
                                            <ul class="mt-1 list-disc pl-4 text-slate-600">@foreach($h->lignes() as $ligne)<li>{{ $ligne }}</li>@endforeach</ul>
                                            @if($h->motif)<p class="mt-1 italic text-slate-500">« {{ $h->motif }} »</p>@endif
                                        </li>
                                    @empty
                                        <li class="text-xs text-slate-400">Aucune modification enregistrée.</li>
                                    @endforelse
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
            </tbody>
        @empty
            <tbody><tr><td colspan="8" class="px-5 py-10 text-center text-slate-500">Aucun membre du personnel.</td></tr></tbody>
        @endforelse
    </table>
</div>
