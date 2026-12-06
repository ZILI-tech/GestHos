{{-- Caisses fermées avec moins d'espèces que le fond initial : bandeau rouge (comptabilité et direction) --}}
@php $alertesCaisse = \App\Models\SessionCaisse::alertesNonTraitees()->with('caissier')->latest('fermee_at')->get(); @endphp
@foreach($alertesCaisse as $s)
    <div class="mb-3 flex flex-wrap items-center gap-3 rounded-2xl border-2 border-red-400 bg-red-600 px-5 py-3 text-white shadow-lg">
        <span class="relative flex h-3 w-3"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white opacity-75"></span><span class="relative inline-flex h-3 w-3 rounded-full bg-white"></span></span>
        <span class="text-sm font-extrabold uppercase tracking-wide">Caisse sous le fond initial</span>
        <span class="min-w-0 flex-1 text-sm">{{ $s->caissier?->name }} · fermée le {{ $s->fermee_at?->format('d/m/Y à H:i') }} :
            {{ number_format((float) $s->montant_compte, 0, ',', ' ') }} comptés pour un fond de {{ number_format((float) $s->fond_initial, 0, ',', ' ') }} {{ config('gesthos.devise') }}
            — <strong>il manque {{ number_format((float) $s->fond_initial - (float) $s->montant_compte, 0, ',', ' ') }} {{ config('gesthos.devise') }}</strong>@if($s->notes) · note : « {{ $s->notes }} »@endif</span>
        <form method="POST" action="{{ route('compta.sessions.alerte', $s) }}">@csrf
            <button class="rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-red-700 hover:bg-red-50">Marquer comme traitée</button></form>
    </div>
@endforeach
