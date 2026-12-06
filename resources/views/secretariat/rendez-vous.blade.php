<x-app-layout title="Rendez-vous" header="Rendez-vous de suivi">
    @php $tel = fn ($t) => preg_replace('/[^0-9+]/', '', (string) $t); @endphp
    <x-page-header title="Rendez-vous de suivi" subtitle="Quand un patient manque son rendez-vous, le médecin en fixe un nouveau : prévenez le patient par téléphone ou via l'appli." />

    @error('rendez_vous')<p class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ $message }}</p>@enderror

    <x-card title="Nouveaux rendez-vous à communiquer" :subtitle="$aPrevenir->isEmpty() ? 'Rien à faire pour le moment.' : $aPrevenir->count().' patient(s) à prévenir'" :padding="false" accent="red">
        @if($aPrevenir->isEmpty())
            <div class="p-5"><x-empty title="Aucun patient à prévenir" text="Les rendez-vous reprogrammés par les médecins après une absence apparaissent ici, avec les coordonnées du patient." /></div>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach($aPrevenir as $r)
                    @php $p = $r->dossier->patient; @endphp
                    <li id="rdv-{{ $r->id }}" class="flex flex-wrap items-center gap-4 px-5 py-4">
                        <div class="min-w-0 flex-1">
                            <p class="font-bold text-slate-900">{{ $p->name }} <span class="font-mono text-xs font-normal text-slate-400">{{ $r->dossier->code_acces }}</span>
                                <x-badge color="amber" size="xs">{{ $r->rangLibelle() }} {{ $r->reprogrammation }}/{{ \App\Models\RendezVous::REPROGRAMMATIONS_MAX }}</x-badge></p>
                            <p class="mt-1 text-sm text-slate-700">Nouveau rendez-vous : <strong>{{ $r->date_prevue->translatedFormat('l d F Y à H:i') }}</strong>@if($r->medecin) avec le Dr {{ $r->medecin->name }}@endif</p>
                            <p class="mt-1 text-xs text-slate-500">
                                Tél. {{ $p->telephone ?: 'non renseigné' }}@if($p->email) · {{ $p->email }}@endif
                                @if($p->adresse ?? null) · {{ $p->adresse }}@endif
                                @if($r->dossier->accompagnant) · accompagnant : {{ $r->dossier->accompagnant }}@endif
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if($p->telephone)
                                <a href="tel:{{ $tel($p->telephone) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">📞 Appeler</a>
                                <form method="POST" action="{{ route('secretariat.rendez-vous.communiquer', $r) }}">@csrf<input type="hidden" name="mode" value="telephone">
                                    <button class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Prévenu par téléphone ✓</button></form>
                            @endif
                            <form method="POST" action="{{ route('secretariat.rendez-vous.communiquer', $r) }}">@csrf<input type="hidden" name="mode" value="appli">
                                <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-bold text-white hover:bg-brand-700">Notifier via l'appli</button></form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <x-card title="Rendez-vous des 7 prochains jours" :padding="false">
            <ul class="divide-y divide-slate-100">
                @forelse($prochains as $r)
                    @php $p = $r->dossier->patient; @endphp
                    <li class="flex items-center gap-3 px-5 py-3 text-sm">
                        <div class="w-28 shrink-0 text-xs font-bold text-slate-600">{{ $r->date_prevue->translatedFormat('D d/m') }}<span class="block text-base text-slate-900">{{ $r->date_prevue->format('H:i') }}</span></div>
                        <div class="min-w-0 flex-1"><p class="font-semibold">{{ $p->name }} <span class="font-mono text-xs text-slate-400">{{ $r->dossier->code_acces }}</span></p>
                            <p class="text-xs text-slate-500">@if($r->medecin)Dr {{ $r->medecin->name }} · @endif{{ $r->rangLibelle() }}@if($r->communique_at) · prévenu {{ $r->communique_mode === 'appli' ? 'via l\'appli' : 'par téléphone' }}@endif</p></div>
                        @if($p->telephone)<a href="tel:{{ $tel($p->telephone) }}" class="text-xs font-semibold text-emerald-700 hover:underline">{{ $p->telephone }}</a>@endif
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-slate-500">Aucun rendez-vous dans les 7 prochains jours.</li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Absences récentes (30 jours)" :padding="false">
            <ul class="divide-y divide-slate-100">
                @forelse($absents as $r)
                    <li class="flex items-center gap-3 px-5 py-3 text-sm">
                        <div class="min-w-0 flex-1"><p class="font-semibold">{{ $r->dossier->patient->name }}</p>
                            <p class="text-xs text-slate-500">{{ $r->rangLibelle() }} du {{ $r->date_prevue->format('d/m/Y à H:i') }}@if($r->medecin) · Dr {{ $r->medecin->name }}@endif</p></div>
                        <x-badge :color="$r->statutColor()" size="xs">{{ $r->suiviArrete() ? '3e absence — suivi arrêté' : $r->statutLabel() }}</x-badge>
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-slate-500">Aucune absence récente.</li>
                @endforelse
            </ul>
        </x-card>
    </div>
</x-app-layout>
