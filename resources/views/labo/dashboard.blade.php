<x-app-layout title="Laboratoire" header="Laboratoire & imagerie">
    <x-page-header title="Plateau technique" subtitle="Demandes d'analyses et d'imagerie transmises automatiquement par les médecins, avec identité et code du patient." />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="En attente" :value="$stats['attente']" color="amber" :hint="$stats['urgentes'].' urgente(s)'" />
        <x-stat label="En cours d'analyse" :value="$stats['en_cours']" color="brand" />
        <x-stat label="Publiés aujourd'hui" :value="$stats['publiees_jour']" color="emerald" />
        <x-stat label="Labo / Imagerie" :value="$stats['labo'].' / '.$stats['radio']" color="violet" hint="Répartition des demandes en attente" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Demandes en attente" subtitle="Urgences en premier, puis ordre d'arrivée" :padding="false" accent="amber">
                @if($enAttente->isEmpty())<div class="p-5"><x-empty title="Aucune demande en attente" /></div>@else
                    <ul class="divide-y divide-slate-100">
                        @foreach($enAttente as $ex)
                            <li class="flex flex-wrap items-center gap-4 px-5 py-3 {{ $ex->estUrgente() ? 'bg-red-50/60' : '' }}">
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('labo.demandes.show', $ex) }}" class="font-semibold text-slate-900 hover:text-brand-600">{{ $ex->libelle }}</a>
                                    <x-badge :color="$ex->type === 'laboratoire' ? 'violet' : 'indigo'" size="xs">{{ $ex->typeLabel() }}</x-badge>
                                    @if($ex->estUrgente())<x-badge color="red" size="xs" dot>Urgent</x-badge>@endif
                                    <p class="text-xs text-slate-500">{{ $ex->dossier->patient->name }} · {{ $ex->dossier->code_acces }} · Dr {{ $ex->medecin?->name }} · {{ $ex->created_at->diffForHumans() }}</p>
                                </div>
                                @if((float) $ex->prix > 0)
                                    <form method="POST" action="{{ route('labo.demandes.prendre', $ex) }}">@csrf<button class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-600">Prendre en charge</button></form>
                                @else
                                    <a href="{{ route('labo.demandes.show', $ex) }}" class="rounded-lg bg-amber-100 px-3 py-1.5 text-xs font-bold text-amber-800 hover:bg-amber-200">Tarif à fixer</a>
                                @endif
                                <a href="{{ route('labo.demandes.show', $ex) }}" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Publier</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            <x-card title="En cours d'analyse" :padding="false" accent="brand">
                @if($enCours->isEmpty())<div class="p-5"><x-empty title="Aucune analyse en cours" /></div>@else
                    <ul class="divide-y divide-slate-100">
                        @foreach($enCours as $ex)
                            <li class="flex items-center gap-4 px-5 py-3">
                                <div class="min-w-0 flex-1"><a href="{{ route('labo.demandes.show', $ex) }}" class="font-semibold hover:text-brand-600">{{ $ex->libelle }}</a><p class="text-xs text-slate-500">{{ $ex->dossier->patient->name }} · depuis {{ $ex->prise_en_charge_at?->diffForHumans() }}</p></div>
                                <a href="{{ route('labo.demandes.show', $ex) }}" class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-brand-700">Publier le compte-rendu</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>
        <x-card title="Publiés aujourd'hui" :padding="false" accent="emerald">
            @if($publieesJour->isEmpty())<div class="p-5 text-sm text-slate-500">Aucun compte-rendu publié aujourd'hui.</div>@else
                <ul class="divide-y divide-slate-100">
                    @foreach($publieesJour as $ex)<li class="px-5 py-3 text-sm"><a href="{{ route('labo.demandes.show', $ex) }}" class="font-semibold hover:text-brand-600">{{ $ex->libelle }}</a><p class="text-xs text-slate-500">{{ $ex->dossier->patient->name }} · {{ $ex->publiee_at->format('H:i') }}</p></li>@endforeach
                </ul>
            @endif
        </x-card>
    </div>
</x-app-layout>
