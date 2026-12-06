<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <title>Demande de {{ mb_strtolower($demande->typeLabel()) }} {{ $demande->numero }} — {{ $demande->user->name }}</title>
    @php
        $u = auth()->user();
        $retour = $u->hasRole('superadmin') ? route('admin.absences.index') : ($demande->user_id === $u->id ? route('absences.index') : url()->previous());
        $titre = $demande->type === 'conge' ? 'DEMANDE DE CONGÉ' : 'DEMANDE DE PERMISSION';
    @endphp
    <style>
        body { font-family: Inter, Arial, sans-serif; color: #0f172a; margin: 0; padding: 32px; font-size: 13px; background: #f8fafc; }
        .page { max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 36px 40px; }
        h1 { font-size: 20px; margin: 0; letter-spacing: .02em; } h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .08em; color: #0f766e; border-bottom: 2px solid #0f766e; padding-bottom: 4px; margin: 26px 0 10px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #cbd5e1; padding-bottom: 14px; }
        .muted { color: #64748b; }
        table { width: 100%; border-collapse: collapse; } td, th { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; } th { width: 38%; color: #475569; font-weight: 600; }
        .urgent { display: inline-block; margin-top: 6px; padding: 3px 10px; border-radius: 999px; background: #dc2626; color: #fff; font-weight: 800; font-size: 11px; letter-spacing: .06em; }
        .decision { border: 2px solid #e2e8f0; border-radius: 10px; padding: 14px; }
        .case { display: inline-block; width: 13px; height: 13px; border: 1.5px solid #0f172a; margin-right: 6px; vertical-align: -2px; text-align: center; line-height: 12px; font-size: 11px; font-weight: 800; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 34px; align-items: start; }
        .foot { margin-top: 28px; font-size: 10px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 8px; display: flex; justify-content: space-between; }
        .noprint a, .noprint button { padding: 8px 14px; border-radius: 8px; border: 0; background: #0f172a; color: #fff; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 13px; display: inline-block; }
        .noprint a.sec { background: #fff; color: #0f172a; border: 1px solid #cbd5e1; }
        .flash { max-width: 820px; margin: 0 auto 12px; padding: 10px 14px; border-radius: 10px; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; font-weight: 600; }
        @media print { .noprint, .flash { display: none !important; } body { padding: 0; background: #fff; } .page { border: 0; padding: 0; } }
    </style>
</head>
<body>
    @if(session('success'))<div class="flash">{{ session('success') }}</div>@endif
    <div class="noprint" style="max-width:820px;margin:0 auto 14px;display:flex;gap:8px;">
        <button onclick="window.print()">Imprimer</button>
        <a class="sec" href="{{ $retour }}">Retour</a>
    </div>

    <div class="page">
        <div class="head">
            <div>
                <img src="{{ asset('images/gesthos-logo.png') }}" alt="GestHos" style="height:38px;width:auto;display:block;margin-bottom:4px">
                <div class="muted">{{ config('gesthos.etablissement') }}</div>
            </div>
            <div style="text-align:right">
                <h1>{{ $titre }}</h1>
                <div class="muted">Réf. <strong>{{ $demande->numero }}</strong></div>
                <div class="muted">Envoyée le {{ $demande->created_at->format('d/m/Y à H:i') }}</div>
                @if($demande->urgente)<span class="urgent">URGENTE</span>@endif
            </div>
        </div>

        <p style="margin-top:18px;">À l'attention de <strong>Monsieur / Madame le Directeur</strong>,</p>
        <p>Je soussigné(e) <strong>{{ $demande->user->name }}</strong> sollicite {{ $demande->type === 'conge' ? 'un congé' : 'une permission d\'absence' }} selon les indications ci-dessous.</p>

        <h2>Employé</h2>
        <table>
            <tr><th>Nom et prénoms</th><td><strong>{{ $demande->user->name }}</strong></td></tr>
            <tr><th>Fonction / service</th><td>{{ $demande->user->roleLabel() }}{{ $demande->user->bloc ? ' — '.$demande->user->bloc->nom : '' }}</td></tr>
            @if($demande->user->profilSalarial?->date_embauche)<tr><th>Date d'embauche</th><td>{{ $demande->user->profilSalarial->date_embauche->format('d/m/Y') }}</td></tr>@endif
        </table>

        <h2>Objet de la demande</h2>
        <table>
            <tr><th>Type</th><td>{{ $demande->typeLabel() }} — {{ $demande->natureLabel() }}</td></tr>
            <tr><th>Période</th><td><strong>{{ ucfirst($demande->periodeLibelle()) }}</strong></td></tr>
            <tr><th>Durée</th><td>{{ $demande->dureeLibelle() }}</td></tr>
            <tr><th>Motif</th><td>{{ $demande->motif }}</td></tr>
            <tr><th>Remplacé(e) par</th><td>{{ $demande->interim ?: 'Non précisé' }}</td></tr>
            <tr><th>Joignable pendant l'absence</th><td>{{ $demande->contact ?: '—' }}</td></tr>
            <tr><th>Absences accordées en {{ $demande->date_debut->year }}</th><td>@forelse($historique as $h){{ $h->numero }} : {{ $h->natureLabel() }}, {{ $h->periodeLibelle() }} ({{ $h->dureeLibelle() }})<br>@empty Aucune @endforelse</td></tr>
        </table>

        <h2>Décision du Directeur</h2>
        <div class="decision">
            <p>
                <span class="case">{{ $demande->statut === 'approuvee' ? '✓' : '' }}</span> Accordée
                &nbsp;&nbsp;&nbsp;&nbsp;
                <span class="case">{{ $demande->statut === 'refusee' ? '✓' : '' }}</span> Refusée
            </p>
            @if($demande->decision_at)
                <p class="muted">Décision prise le {{ $demande->decision_at->format('d/m/Y à H:i') }} par {{ $demande->decideur?->name }}.</p>
                @if($demande->decision_commentaire)<p>Observations : {{ $demande->decision_commentaire }}</p>@endif
            @elseif($demande->statut === 'annulee')
                <p class="muted">Demande annulée par l'employé le {{ $demande->annulee_at?->format('d/m/Y à H:i') }}.</p>
            @else
                <p class="muted">En attente de la décision du Directeur.</p>
            @endif
        </div>

        <div class="signatures">
            <x-signature :document="$demande" role="employe" />
            <x-signature :document="$demande" role="directeur" />
        </div>

        <div class="foot"><span>Document généré automatiquement par GestHos — horodatage serveur, journal d'activité conservé.</span><span>{{ $demande->numero }}</span></div>
    </div>
</body>
</html>
