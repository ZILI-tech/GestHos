{{-- Suivi chronologique des observations et diagnostics datés --}}
@if($observations->isNotEmpty())
    <div class="{{ $modifiable ? 'border-t border-slate-100 pt-4' : '' }}">
        @if($modifiable)<p class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Suivi chronologique ({{ $observations->count() }})</p>@endif
        <ol class="relative space-y-3 border-l-2 border-emerald-100 pl-4">
            @foreach($observations as $o)
                <li class="relative" id="observation-{{ $o->id }}">
                    <span class="absolute -left-[23px] top-1.5 h-3 w-3 rounded-full border-2 border-white bg-emerald-500"></span>
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-sm font-bold text-slate-900">{{ $o->date_observation->translatedFormat('l d F Y') }} <span class="font-semibold text-slate-500">à {{ $o->date_observation->format('H:i') }}</span></p>
                        @if($o->medecin)<span class="text-xs text-slate-500">· Dr {{ $o->medecin->name }}</span>@endif
                        @if($o->updated_at && $o->created_at && $o->updated_at->gt($o->created_at->copy()->addSeconds(5)))<span class="text-[11px] text-amber-700">· corrigée le {{ $o->updated_at->format('d/m/Y H:i') }}</span>@endif
                        @if($modifiable && ($o->medecin_id === auth()->id() || auth()->user()->isSuperAdmin()))
                            <button type="button" @click="charger({{ $o->id }})" class="ml-auto text-xs font-semibold text-brand-600 hover:underline">Corriger</button>
                        @endif
                    </div>
                    @if($o->observations)<p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ $o->observations }}</p>@endif
                    @if($o->diagnostic)<p class="mt-1 text-sm"><span class="font-bold">Diagnostic :</span> {{ $o->diagnostic }}@if($o->code_cim) <x-badge color="indigo" size="xs">CIM-11 {{ $o->code_cim }}</x-badge> {{ $o->libelle_cim }}@endif</p>@endif
                </li>
            @endforeach
        </ol>
    </div>
@endif
