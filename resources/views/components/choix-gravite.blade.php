@props(['name' => 'gravite', 'selected' => 'moyenne', 'descriptions' => true])
@php
    // Classes écrites en toutes lettres : Tailwind ne génère que les classes qu'il trouve dans les fichiers
    // (une classe construite dynamiquement, ex. "has-[:checked]:bg-{{ $c }}-50", n'existe pas dans le CSS).
    $options = [
        'faible' => ['Faible', 'Gênant mais supportable', 'has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50 has-[:checked]:ring-2 has-[:checked]:ring-emerald-200', 'bg-emerald-500'],
        'moyenne' => ['Moyenne', 'Besoin de consulter rapidement', 'has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50 has-[:checked]:ring-2 has-[:checked]:ring-amber-200', 'bg-amber-500'],
        'elevee' => ['Élevée', 'Douleur forte, état inquiétant', 'has-[:checked]:border-orange-500 has-[:checked]:bg-orange-50 has-[:checked]:ring-2 has-[:checked]:ring-orange-200', 'bg-orange-500'],
        'critique' => ['Critique', 'Urgence vitale', 'has-[:checked]:border-red-500 has-[:checked]:bg-red-50 has-[:checked]:ring-2 has-[:checked]:ring-red-200', 'bg-red-500'],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'grid grid-cols-2 gap-2 sm:grid-cols-4']) }} role="radiogroup">
    @foreach($options as $valeur => [$libelle, $description, $classes, $pastille])
        <label class="relative cursor-pointer rounded-xl border-2 border-slate-200 bg-white p-3 text-xs transition hover:border-slate-300 {{ $classes }}">
            <input type="radio" name="{{ $name }}" value="{{ $valeur }}" class="peer sr-only" @checked($selected === $valeur) required>
            <span class="flex items-center gap-1.5 pr-5 font-bold text-slate-800"><span class="h-2 w-2 flex-shrink-0 rounded-full {{ $pastille }}"></span>{{ $libelle }}</span>
            @if($descriptions)<span class="mt-0.5 block text-slate-500">{{ $description }}</span>@endif
            <span class="absolute right-2 top-2 hidden h-5 w-5 items-center justify-center rounded-full bg-slate-900 text-[10px] font-bold text-white peer-checked:flex" aria-hidden="true">✓</span>
        </label>
    @endforeach
</div>
