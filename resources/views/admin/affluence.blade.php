<x-app-layout title="Prédiction d'affluence" header="Prédiction d'affluence">
    @php $maxH = max(1, max($parHeure)); @endphp
    <x-page-header title="Prédiction d'affluence" :subtitle="'Modèle statistique : moyenne des admissions par jour et par heure sur les '.$semaines.' dernières semaines ('.$total.' dossiers analysés), projetée sur 7 jours. Aide à l\'optimisation des plannings de garde.'" />

    <div class="grid gap-6 xl:grid-cols-3">
        <x-card title="Prévision à 7 jours" :padding="false" class="xl:col-span-2" accent="brand">
            <div class="grid grid-cols-7 divide-x divide-slate-100">
                @foreach($previsions as $p)
                    @php $c = ['forte' => 'red', 'moyenne' => 'amber', 'faible' => 'emerald'][$p['niveau']]; @endphp
                    <div class="p-4 text-center">
                        <p class="text-xs font-bold uppercase text-slate-500">{{ substr($p['jour'], 0, 3) }}</p>
                        <p class="text-xs text-slate-400">{{ $p['date']->format('d/m') }}</p>
                        <p class="mt-3 text-2xl font-extrabold text-{{ $c }}-600 tabular-nums">{{ $p['prevision'] }}</p>
                        <p class="text-[10px] text-slate-400">patients attendus</p>
                        <div class="mt-2"><x-badge :color="$c" size="xs">{{ ucfirst($p['niveau']) }}</x-badge></div>
                    </div>
                @endforeach
            </div>
            <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">Seuils : faible &lt; 7 · moyenne 7–14 · forte ≥ 15 admissions/jour. Renforcez les gardes les jours à forte affluence.</p>
        </x-card>
        <x-card title="Heures de pointe" subtitle="Moyenne d'admissions par heure et par jour">
            <ul class="space-y-2 text-sm">
                @foreach($heuresPic as $h)<li class="flex items-center justify-between"><span class="font-mono font-semibold">{{ sprintf('%02dh–%02dh', $h['h'], $h['h'] + 1) }}</span><span class="tabular-nums text-slate-600">{{ $h['moy'] }} / jour</span></li>@endforeach
            </ul>
        </x-card>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <x-card title="Profil horaire des admissions" class="xl:col-span-2">
            <div class="flex h-40 items-end gap-1">
                @foreach($parHeure as $h => $n)
                    <div class="group relative flex flex-1 flex-col items-center justify-end"><div class="w-full rounded-t bg-gradient-to-t from-brand-600 to-accent-500" style="height: {{ max(2, $n / $maxH * 100) }}%"></div><span class="absolute -top-5 hidden rounded bg-slate-900 px-1 text-[10px] text-white group-hover:block">{{ $n }}</span></div>
                @endforeach
            </div>
            <div class="mt-1 flex justify-between text-[10px] text-slate-400"><span>00h</span><span>06h</span><span>12h</span><span>18h</span><span>23h</span></div>
        </x-card>
        <x-card title="Charge actuelle des blocs" :padding="false">
            <ul class="divide-y divide-slate-100">
                @foreach($blocsCharge as $bc)
                    <li class="px-5 py-3 text-sm"><div class="flex justify-between"><span class="font-semibold">{{ $bc['bloc']->nom }}</span><span class="text-xs text-slate-500">{{ $bc['medecins'] }}/{{ $bc['total_medecins'] }} méd. en garde</span></div><div class="mt-1.5 h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full {{ $bc['occupation'] >= 90 ? 'bg-red-500' : ($bc['occupation'] >= 60 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width: {{ min(100, $bc['occupation']) }}%"></div></div>@if($bc['total_medecins'] === 0)<p class="mt-1 text-[11px] text-red-600">Aucun médecin affecté à ce bloc.</p>@endif</li>
                @endforeach
            </ul>
        </x-card>
    </div>
</x-app-layout>
