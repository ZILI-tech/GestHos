<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <title>Demande d'avance sur salaire {{ $avance->numero }} — {{ $avance->user->name }}</title>
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $profil = $avance->user->profilSalarial;
        $pct = $avance->pourcentageSalaire();
        $plafond = (int) round((float) config('gesthos.paie.avance_plafond_conseille', 0.5) * 100);
        $retour = auth()->user()->hasRole('superadmin') ? route('admin.avances.index') : (auth()->user()->hasRole('comptable') ? route('compta.avances.index') : route('salaire.mon'));
    @endphp
    <style>
        body { font-family: Inter, Arial, sans-serif; color: #0f172a; margin: 0; padding: 32px; font-size: 13px; background: #f8fafc; }
        .page { max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 36px 40px; }
        h1 { font-size: 20px; margin: 0; letter-spacing: .02em; } h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .08em; color: #6d28d9; border-bottom: 2px solid #6d28d9; padding-bottom: 4px; margin: 26px 0 10px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #cbd5e1; padding-bottom: 14px; }
        .muted { color: #64748b; } .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 28px; }
        table { width: 100%; border-collapse: collapse; } td, th { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; } th { width: 42%; color: #475569; font-weight: 600; }
        .montant { font-size: 22px; font-weight: 800; } .lettres { font-style: italic; color: #334155; }
        .alerte { margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
        .decision { border: 2px solid #e2e8f0; border-radius: 10px; padding: 14px; }
        .case { display: inline-block; width: 13px; height: 13px; border: 1.5px solid #0f172a; margin-right: 6px; vertical-align: -2px; text-align: center; line-height: 12px; font-size: 11px; font-weight: 800; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px; margin-top: 34px; align-items: start; }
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
                <div class="muted">Service de la comptabilité</div>
            </div>
            <div style="text-align:right">
                <h1>DEMANDE D'AVANCE SUR SALAIRE</h1>
                <div class="muted">Réf. <strong>{{ $avance->numero }}</strong></div>
                <div class="muted">Établie le {{ $avance->created_at->format('d/m/Y à H:i') }}</div>
            </div>
        </div>

        <p style="margin-top:18px;">À l'attention de <strong>Monsieur / Madame le Directeur</strong>,</p>
        <p>Le service de la comptabilité transmet, pour étude et décision, la demande d'avance sur salaire présentée par l'employé ci-dessous.</p>

        <h2>Employé</h2>
        <table>
            <tr><th>Nom et prénoms</th><td><strong>{{ $avance->user->name }}</strong></td></tr>
            <tr><th>Fonction</th><td>{{ $avance->user->roleLabel() }}{{ $avance->user->bloc ? ' — '.$avance->user->bloc->nom : '' }}</td></tr>
            <tr><th>Statut</th><td>{{ $profil?->statutLibelle() ?? '—' }}</td></tr>
            <tr><th>Date d'embauche</th><td>{{ $profil?->date_embauche?->format('d/m/Y') ?? '—' }}{{ $profil?->date_embauche ? ' ('.$profil->ancienneteAnnees().' an(s) d\'ancienneté)' : '' }}</td></tr>
            <tr><th>Salaire de base mensuel</th><td>{{ $fmt($avance->salaire_reference) }} {{ $devise }}</td></tr>
        </table>

        <h2>Objet de la demande</h2>
        <table>
            <tr><th>Montant de l'avance demandée</th><td><span class="montant">{{ $fmt($avance->montant) }} {{ $devise }}</span><br><span class="lettres">Soit {{ \App\Support\MontantEnLettres::convertir((float) $avance->montant, $devise) }}</span></td></tr>
            <tr><th>Part du salaire de base</th><td>{{ $pct !== null ? $pct.' %' : '—' }}</td></tr>
            <tr><th>Remboursement</th><td>Retenue en une fois sur le salaire <strong>{{ $avance->moisRetenueDe() }}</strong></td></tr>
            <tr><th>Motif invoqué</th><td>{{ $avance->motif ?: 'Non précisé' }}</td></tr>
            <tr><th>Avances accordées sur les 12 derniers mois</th><td>@forelse($autres as $o){{ $o->numero }} : {{ $fmt($o->montant) }} ({{ $o->statutLabel() }})<br>@empty Aucune @endforelse</td></tr>
        </table>
        @if($pct !== null && $pct > $plafond)
            <div class="alerte">Attention : cette avance représente {{ $pct }} % du salaire de base, au-delà du plafond conseillé de {{ $plafond }} %.</div>
        @endif

        <h2>Décision du Directeur</h2>
        <div class="decision">
            <p>
                <span class="case">{{ in_array($avance->statut, ['approuvee', 'deduite'], true) ? '✓' : '' }}</span> Avance accordée
                &nbsp;&nbsp;&nbsp;&nbsp;
                <span class="case">{{ $avance->statut === 'refusee' ? '✓' : '' }}</span> Avance refusée
            </p>
            @if($avance->decision_at)
                <p class="muted">Décision prise le {{ $avance->decision_at->format('d/m/Y à H:i') }} par {{ $avance->decideur?->name }}.</p>
                @if($avance->decision_commentaire)<p>Observations : {{ $avance->decision_commentaire }}</p>@endif
            @else
                <p class="muted">En attente de la décision du Directeur.</p>
            @endif
            @if($avance->versee_at)
                <p>Avance versée le {{ $avance->versee_at->format('d/m/Y') }} ({{ \App\Models\ProfilSalarial::MODES_VERSEMENT[$avance->mode_versement] ?? $avance->mode_versement }}) par {{ $avance->verseePar?->name }}.</p>
            @endif
        </div>

        <div class="signatures">
            <x-signature :document="$avance" role="employe" />
            <x-signature :document="$avance" role="comptable" />
            <x-signature :document="$avance" role="directeur" />
        </div>

        <div class="foot"><span>Document généré automatiquement par GestHos — horodatage serveur, journal d'activité conservé.</span><span>{{ $avance->numero }}</span></div>
    </div>
</body>
</html>
