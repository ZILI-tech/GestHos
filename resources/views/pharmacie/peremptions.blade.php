<x-app-layout title="Péremptions" header="Gestion des péremptions">
    <x-page-header title="Péremptions" :subtitle="'Lots périmés à retirer et lots expirant dans les '.$alerteJours.' prochains jours.'" />
    <div class="grid gap-6 lg:grid-cols-2">
        <x-card title="Lots périmés" :subtitle="$perimes->count().' lot(s) encore en stock'" :padding="false" accent="red">
            @if($perimes->isEmpty())<div class="p-5"><x-empty title="Aucun lot périmé en stock" /></div>@else
                <ul class="divide-y divide-slate-100">
                    @foreach($perimes as $l)
                        <li class="flex items-center gap-3 px-5 py-3 text-sm">
                            <div class="min-w-0 flex-1"><a href="{{ route('pharmacie.stocks.show', $l->medicament) }}" class="font-semibold hover:text-brand-600">{{ $l->medicament->libelle() }}</a><p class="text-xs text-slate-500">Lot {{ $l->numero_lot }} · {{ $l->quantite }} unité(s) · expiré le {{ $l->date_expiration->format('d/m/Y') }}</p></div>
                            <form method="POST" action="{{ route('pharmacie.lots.perime', $l) }}" onsubmit="return confirm('Retirer ce lot périmé du stock ?')">@csrf<button class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-red-700">Retirer</button></form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
        <x-card title="Péremption imminente" :subtitle="$expirants->count().' lot(s) à écouler en priorité (FEFO)'" :padding="false" accent="amber">
            @if($expirants->isEmpty())<div class="p-5"><x-empty title="Aucun lot proche de la péremption" /></div>@else
                <ul class="divide-y divide-slate-100">
                    @foreach($expirants as $l)
                        <li class="flex items-center gap-3 px-5 py-3 text-sm">
                            <div class="min-w-0 flex-1"><a href="{{ route('pharmacie.stocks.show', $l->medicament) }}" class="font-semibold hover:text-brand-600">{{ $l->medicament->libelle() }}</a><p class="text-xs text-slate-500">Lot {{ $l->numero_lot }} · {{ $l->quantite }} unité(s) · expire le {{ $l->date_expiration->format('d/m/Y') }}</p></div>
                            <x-badge :color="$l->joursAvantPeremption() <= config('gesthos.peremption_critique_jours') ? 'orange' : 'amber'" dot>J-{{ $l->joursAvantPeremption() }}</x-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</x-app-layout>
