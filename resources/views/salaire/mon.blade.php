<x-app-layout title="Mon salaire" header="Mon salaire">
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $profil = $user->profilSalarial;
        $dernier = $bulletins->first();
    @endphp
    <x-page-header title="Mon salaire" subtitle="Vos salaires annoncés par la comptabilité, vos jours de garde et vos avances sur salaire." />

    @if($dernier && $dernier->annonce_at && $dernier->annonce_at->gt(now()->subDays(45)))
        <div class="mb-6 overflow-hidden rounded-3xl border border-emerald-200 bg-gradient-to-r from-emerald-50 to-teal-50 p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-emerald-700">Salaire {{ $dernier->periode->deMois() }}</p>
                    <p class="mt-1 text-2xl font-extrabold text-emerald-900">{{ ['especes' => 'Votre salaire est prêt', 'mobile_money' => 'Votre salaire a été envoyé'][$dernier->mode_versement] ?? 'Votre salaire a été viré' }}</p>
                    <p class="mt-1 text-sm text-emerald-800">{{ $dernier->phraseAnnonce() }}</p>
                    <p class="mt-1 text-xs text-emerald-700/80">Annoncé le {{ $dernier->annonce_at->format('d/m/Y à H:i') }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs font-semibold uppercase text-emerald-700">Net</p>
                    <p class="text-4xl font-extrabold tabular-nums text-emerald-900">{{ $fmt($dernier->net_a_payer) }} <span class="text-base">{{ $devise }}</span></p>
                    <a href="{{ route('paie.bulletins.show', $dernier) }}" target="_blank" class="mt-2 inline-flex rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700">Voir mon bulletin</a>
                </div>
            </div>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Salaire de base" :value="$profil && (float) $profil->salaire_base > 0 ? $fmt($profil->salaire_base).' '.$devise : 'Non fixé'" color="brand" />
        <x-stat label="Prime par jour de garde" :value="$profil && (float) $profil->prime_garde_unitaire > 0 ? $fmt($profil->prime_garde_unitaire).' '.$devise : '—'" color="cyan" />
        @php $minGarde = (int) config('gesthos.garde_heures_minimum', 0); @endphp
        <x-stat label="Gardes payables ce mois-ci" :value="$joursGardeMois" color="emerald" :hint="($minGarde > 0 ? 'Journées d\'au moins '.$minGarde.' h pointées' : 'Journées pointées').($profil && (float) $profil->prime_garde_unitaire > 0 ? ' · prime estimée : '.$fmt($joursGardeMois * (float) $profil->prime_garde_unitaire).' '.$devise : '')" />
        <x-stat label="Mode de versement" :value="$profil?->modeVersementLibelle() ?? '—'" color="violet" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <x-card title="Mes bulletins de salaire" :padding="false" class="xl:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Mois</th><th class="px-5 py-3 text-right">Base</th><th class="px-5 py-3 text-right">Garde</th><th class="px-5 py-3 text-right">Primes − retenues</th><th class="px-5 py-3 text-right">Net</th><th class="px-5 py-3">Versement</th><th class="px-5 py-3"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($bulletins as $b)
                            <tr class="hover:bg-slate-50">
                                <td class="px-5 py-3 font-semibold">{{ $b->periode->libelle() }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $fmt($b->salaire_base) }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $fmt($b->prime_garde) }}<span class="block text-[11px] text-slate-400">{{ $b->jours_garde }} j</span></td>
                                <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $fmt((float) $b->prime - (float) $b->retenue - (float) $b->avances) }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-extrabold tabular-nums">{{ $fmt($b->net_a_payer) }}</td>
                                <td class="px-5 py-3 text-xs"><x-badge color="emerald" size="xs" dot>{{ $b->etatVersement() }}</x-badge><span class="block text-slate-400">{{ $b->annonce_at?->format('d/m/Y') }} · {{ $b->modeVersementLibelle() }}</span></td>
                                <td class="px-5 py-3 text-right"><a href="{{ route('paie.bulletins.show', $b) }}" target="_blank" class="text-xs font-semibold text-brand-600 hover:underline">Bulletin</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">Aucun salaire annoncé pour l'instant. Vous serez notifié (avec un son) dès que la comptabilité annoncera votre salaire.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Mes avances sur salaire" :padding="false">
            <ul class="divide-y divide-slate-100">
                @forelse($avances as $a)
                    <li class="px-5 py-3 text-sm">
                        <div class="flex items-center justify-between gap-2"><span class="font-bold tabular-nums">{{ $fmt($a->montant) }} {{ $devise }}</span><x-badge :color="$a->statutColor()" size="xs">{{ $a->statutLabel() }}</x-badge></div>
                        <p class="text-xs text-slate-500">{{ $a->numero }} · demandée le {{ $a->created_at->format('d/m/Y') }} · retenue sur {{ $a->moisRetenueLibelle() }}</p>
                        @if($a->versee_at)<p class="text-xs text-emerald-700">Versée le {{ $a->versee_at->format('d/m/Y') }}</p>@endif
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-xs text-slate-500">Aucune avance. Pour en demander une, adressez-vous à la comptabilité.</li>
                @endforelse
            </ul>
        </x-card>
    </div>
</x-app-layout>
