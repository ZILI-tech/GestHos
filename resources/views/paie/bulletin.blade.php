<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <title>Bulletin de salaire {{ $bulletin->periode->libelle() }} — {{ $bulletin->user->name }}</title>
    @php
        $devise = config('gesthos.devise');
        $fmt = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $u = $bulletin->user;
        $profil = $u->profilSalarial;
        $retour = auth()->id() === $u->id ? route('salaire.mon') : (auth()->user()->hasRole('superadmin') ? route('admin.paie.show', $bulletin->periode) : route('compta.paie.show', $bulletin->periode));
    @endphp
    <style>
        body { font-family: Inter, Arial, sans-serif; color: #0f172a; margin: 0; padding: 32px; font-size: 13px; background: #f8fafc; }
        .page { max-width: 760px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 34px 38px; }
        h1 { font-size: 20px; margin: 0; } .muted { color: #64748b; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #cbd5e1; padding-bottom: 14px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 28px; margin-top: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 18px; } th, td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f8fafc; font-size: 11px; text-transform: uppercase; color: #475569; } td.n { text-align: right; font-variant-numeric: tabular-nums; }
        .net td { font-size: 17px; font-weight: 800; background: #ecfdf5; color: #065f46; border-bottom: 0; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; background: #ecfdf5; color: #047857; font-weight: 700; font-size: 11px; }
        .foot { margin-top: 26px; font-size: 10px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 8px; display: flex; justify-content: space-between; }
        .noprint button, .noprint a { padding: 8px 14px; border-radius: 8px; border: 0; background: #0f172a; color: #fff; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 13px; }
        .noprint a { background: #fff; color: #0f172a; border: 1px solid #cbd5e1; }
        @media print { .noprint { display: none !important; } body { padding: 0; background: #fff; } .page { border: 0; padding: 0; } }
    </style>
</head>
<body>
    <div class="noprint" style="max-width:760px;margin:0 auto 14px;display:flex;gap:8px;"><button onclick="window.print()">Imprimer</button><a href="{{ $retour }}">Retour</a></div>
    <div class="page">
        <div class="head">
            <div>
                <img src="{{ asset('images/gesthos-logo.png') }}" alt="GestHos" style="height:38px;width:auto;display:block;margin-bottom:4px">
                <div class="muted">{{ config('gesthos.etablissement') }}</div>
            </div>
            <div style="text-align:right">
                <h1>Bulletin de salaire</h1>
                <div class="muted">Période : <strong>{{ $bulletin->periode->libelle() }}</strong></div>
                @if($bulletin->estAnnonce())<div style="margin-top:4px"><span class="badge">{{ $bulletin->mode_versement === 'especes' ? 'Salaire prêt' : 'Salaire versé' }} le {{ $bulletin->annonce_at?->format('d/m/Y') }}</span></div>@endif
            </div>
        </div>

        <div class="grid">
            <div><span class="muted">Employé :</span> <strong>{{ $u->name }}</strong></div>
            <div><span class="muted">Fonction :</span> {{ $bulletin->fonctionLibelle() }}{{ $u->bloc ? ' — '.$u->bloc->nom : '' }}</div>
            <div><span class="muted">Statut :</span> {{ $profil?->statutLibelle() ?? '—' }}</div>
            <div><span class="muted">Mode de versement :</span> {{ $bulletin->modeVersementLibelle() }}</div>
            <div><span class="muted">Salaire disponible le :</span> {{ $bulletin->date_disponibilite?->format('d/m/Y') ?? '—' }}</div>
            <div><span class="muted">Gardes payées :</span> {{ $bulletin->jours_garde }}@if($bulletin->gardes_pointees) <span class="muted">(sur {{ $bulletin->gardes_pointees }} journée(s) pointée(s), {{ rtrim(rtrim(number_format((float) $bulletin->heures_garde, 1, ',', ' '), '0'), ',') }} h)</span>@endif</div>
        </div>

        <table>
            <thead><tr><th>Élément</th><th>Détail</th><th style="text-align:right">Gains</th><th style="text-align:right">Retenues</th></tr></thead>
            <tbody>
                <tr><td>Salaire de base</td><td class="muted">Grille salariale</td><td class="n">{{ $fmt($bulletin->salaire_base) }}</td><td></td></tr>
                <tr><td>Prime de garde</td><td class="muted">{{ $bulletin->jours_garde }} garde(s) × {{ $fmt($bulletin->prime_garde_unitaire) }}</td><td class="n">{{ $fmt($bulletin->prime_garde) }}</td><td></td></tr>
                @if((float) $bulletin->prime > 0)<tr><td>Prime</td><td class="muted">{{ $bulletin->prime_motif ?: 'Décision de la direction' }}</td><td class="n">{{ $fmt($bulletin->prime) }}</td><td></td></tr>@endif
                @if((float) $bulletin->retenue > 0)<tr><td>Retenue</td><td class="muted">{{ $bulletin->retenue_motif ?: 'Décision de la direction' }}</td><td></td><td class="n">{{ $fmt($bulletin->retenue) }}</td></tr>@endif
                @foreach($bulletin->avancesRetenues as $a)
                    <tr><td>Avance sur salaire</td><td class="muted">{{ $a->numero }} du {{ $a->created_at->format('d/m/Y') }}</td><td></td><td class="n">{{ $fmt($a->montant) }}</td></tr>
                @endforeach
                <tr><td colspan="2" style="text-align:right;font-weight:700">Totaux</td><td class="n" style="font-weight:700">{{ $fmt($bulletin->brut()) }}</td><td class="n" style="font-weight:700">{{ $fmt((float) $bulletin->retenue + (float) $bulletin->avances) }}</td></tr>
                <tr class="net"><td colspan="3">Net à payer</td><td class="n">{{ $fmt($bulletin->net_a_payer) }} {{ $devise }}</td></tr>
            </tbody>
        </table>
        <p class="muted" style="margin-top:8px;font-style:italic">Arrêté à la somme de {{ \App\Support\MontantEnLettres::convertir((float) $bulletin->net_a_payer, $devise) }}.</p>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:30px;align-items:start;">
            <x-signature :document="$bulletin" role="comptable" />
            <x-signature :document="$bulletin" role="employe" />
        </div>

        <div class="foot"><span>Généré par GestHos · validé par la direction le {{ $bulletin->periode->validee_at?->format('d/m/Y à H:i') ?? '—' }}@if($bulletin->annonce_at) · annoncé le {{ $bulletin->annonce_at->format('d/m/Y à H:i') }} par {{ $bulletin->annoncePar?->name }}@endif</span><span>BUL-{{ $bulletin->periode->mois->format('Ym') }}-{{ str_pad((string) $bulletin->id, 5, '0', STR_PAD_LEFT) }}</span></div>
    </div>
</body>
</html>
