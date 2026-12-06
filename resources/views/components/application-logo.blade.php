@props(['mention' => false])
{{-- Logo officiel GestHos (public/images) : le mot seul, ou avec la mention « Hospital Management Software ».
     La hauteur se règle avec une classe h-… (h-9 par défaut). --}}
@php $hauteur = preg_match('/(^|\s)h-/', (string) $attributes->get('class')) ? '' : 'h-9 '; @endphp
<img src="{{ asset($mention ? 'images/gesthos-logo.png' : 'images/gesthos-logo-mot.png') }}"
     alt="GestHos{{ $mention ? ' — Hospital Management Software' : '' }}" draggable="false"
     {{ $attributes->merge(['class' => $hauteur.'w-auto select-none']) }}>
