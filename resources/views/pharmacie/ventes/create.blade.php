<x-app-layout title="Nouvelle vente au comptoir" header="Pharmacie — vente au comptoir">
    @php
        $devise = config('gesthos.devise');
        $lignesInitiales = old('lignes', [['medicament_stock_id' => '', 'quantite' => 1]]);
    @endphp
    <x-page-header title="Nouvelle vente au comptoir" subtitle="Médicaments sans ordonnance, pour un patient ou toute autre personne : le client règle à la caisse, puis vous lui remettez ses médicaments.">
        <a href="{{ route('pharmacie.ventes.index') }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Retour aux ventes</a>
    </x-page-header>

    <form method="POST" action="{{ route('pharmacie.ventes.store') }}" class="grid gap-6 xl:grid-cols-3"
          x-data="{
              meds: @js((object) $medicaments->keyBy('id')->all()),
              lignes: @js(array_values($lignesInitiales)),
              med(l) { return this.meds[l.medicament_stock_id] ?? null; },
              montant(l) { const m = this.med(l); return m ? m.prix * (parseInt(l.quantite) || 0) : 0; },
              get total() { return this.lignes.reduce((s, l) => s + this.montant(l), 0); },
              fmt(n) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(Math.round(n)); }
          }">
        @csrf
        <div class="space-y-6 xl:col-span-2">
            <x-card title="Médicaments" subtitle="Seuls les médicaments disponibles (lots non périmés) sont proposés. Ils sortent du stock selon la règle FEFO." accent="accent">
                @if($medicaments->isEmpty())
                    <x-empty title="Aucun médicament disponible" text="Réceptionnez un lot dans « Stocks & lots » pour pouvoir vendre." />
                @else
                    @error('lignes')<p class="mb-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">{{ $message }}</p>@enderror
                    @if($errors->has('lignes.*'))<p class="mb-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">{{ $errors->first('lignes.*') }}</p>@endif
                    <div class="space-y-3">
                        <template x-for="(l, i) in lignes" :key="i">
                            <div class="grid items-end gap-2 rounded-xl border border-slate-100 p-3 sm:grid-cols-12 sm:border-0 sm:p-0">
                                <div class="sm:col-span-6"><label class="text-[11px] font-bold text-slate-500">Médicament</label>
                                    <select :name="`lignes[${i}][medicament_stock_id]`" x-model="l.medicament_stock_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm" required>
                                        <option value="">Choisir…</option>
                                        @foreach($medicaments as $m)<option value="{{ $m['id'] }}">{{ $m['nom'] }} — {{ number_format($m['prix'], 0, ',', ' ') }} {{ $devise }} · stock {{ $m['dispo'] }}</option>@endforeach
                                    </select></div>
                                <div class="sm:col-span-2"><label class="text-[11px] font-bold text-slate-500">Quantité</label>
                                    <input type="number" min="1" :max="med(l)?.dispo" :name="`lignes[${i}][quantite]`" x-model="l.quantite" class="mt-1 w-full rounded-lg border-slate-300 text-sm" required></div>
                                <div class="sm:col-span-3"><label class="text-[11px] font-bold text-slate-500">Montant</label>
                                    <p class="mt-1 rounded-lg bg-slate-50 px-3 py-2 text-right text-sm font-bold tabular-nums" x-text="fmt(montant(l)) + ' {{ $devise }}'"></p></div>
                                <div class="text-right sm:col-span-1"><button type="button" @click="lignes.splice(i, 1)" x-show="lignes.length > 1" class="text-xs font-semibold text-rose-500 hover:underline">Retirer</button></div>
                                <p x-show="med(l) && (parseInt(l.quantite) || 0) > med(l).dispo" x-cloak class="text-[11px] font-semibold text-rose-600 sm:col-span-12" x-text="`Stock utilisable : ${med(l)?.dispo}`"></p>
                            </div>
                        </template>
                    </div>
                    <button type="button" @click="lignes.push({ medicament_stock_id: '', quantite: 1 })" class="mt-3 text-xs font-semibold text-brand-600 hover:underline">+ Ajouter un médicament</button>
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Client" accent="brand">
                <div class="space-y-3">
                    <div><x-input-label for="client_nom" value="Nom du client *" /><x-text-input id="client_nom" name="client_nom" :value="old('client_nom')" class="mt-1 w-full" required autocomplete="off" />
                        @error('client_nom')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
                    <div><x-input-label for="client_telephone" value="Téléphone" /><x-text-input id="client_telephone" name="client_telephone" :value="old('client_telephone')" class="mt-1 w-full" autocomplete="off" /></div>
                    <div><x-input-label for="allergies" value="Allergies connues du client" />
                        <x-text-input id="allergies" name="allergies" :value="old('allergies')" class="mt-1 w-full" autocomplete="off" placeholder="ex. pénicilline, aspirine (vide si aucune)" />
                        <p class="mt-1 text-[11px] text-slate-500">Demandez-lui : les médicaments de la même famille sont signalés avant la vente.</p></div>
                </div>
            </x-card>

            @if($errors->has('allergie'))
                <div class="rounded-2xl border-2 border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                    <p class="font-extrabold">⚠ Allergie du client</p>
                    <ul class="mt-1 list-disc pl-5">@foreach($errors->get('allergie') as $message)<li>{{ $message }}</li>@endforeach</ul>
                    <label class="mt-2 flex items-start gap-2 text-xs font-semibold"><input type="checkbox" name="confirmer_allergie" value="1" class="mt-0.5 rounded border-rose-400 text-rose-600">
                        <span>Le client maintient son achat en connaissance de cause (conseil donné). Sinon, proposez un autre médicament.</span></label>
                </div>
            @endif

            <x-card title="Total à régler à la caisse" accent="emerald">
                <p class="text-3xl font-extrabold tabular-nums text-slate-900"><span x-text="fmt(total)">0</span> {{ $devise }}</p>
                <p class="mt-1 text-xs text-slate-500">Vente sans ordonnance : pas de tiers-payant. Une facture est émise et les caissiers sont prévenus.</p>
                <button @disabled($medicaments->isEmpty()) class="mt-4 w-full rounded-xl bg-accent-600 px-4 py-3 text-sm font-bold text-white hover:bg-accent-700 disabled:cursor-not-allowed disabled:bg-slate-400">Préparer la vente → caisse</button>
            </x-card>
        </div>
    </form>
</x-app-layout>
