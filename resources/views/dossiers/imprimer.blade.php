<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <title>Dossier {{ $dossier->code_acces }} — {{ $dossier->patient->name }}</title>
    <style>
        body { font-family: Inter, Arial, sans-serif; color: #0f172a; margin: 0; padding: 32px; font-size: 13px; }
        h1 { font-size: 20px; margin: 0; } h2 { font-size: 14px; text-transform: uppercase; letter-spacing: .05em; color: #1d4ed8; border-bottom: 2px solid #1d4ed8; padding-bottom: 4px; margin: 24px 0 10px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #cbd5e1; padding-bottom: 12px; }
        .muted { color: #64748b; } .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 24px; }
        table { width: 100%; border-collapse: collapse; } th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #e2e8f0; } th { background: #f8fafc; font-size: 11px; text-transform: uppercase; color: #475569; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #eff6ff; color: #1d4ed8; font-weight: 700; font-size: 11px; }
        .box { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; white-space: pre-line; }
        .foot { margin-top: 32px; font-size: 11px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 8px; display: flex; justify-content: space-between; }
        @media print { .noprint { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="noprint" style="margin-bottom:16px;"><button onclick="window.print()" style="padding:8px 14px;border-radius:8px;border:0;background:#0f172a;color:#fff;font-weight:700;cursor:pointer;">Imprimer</button></div>
    <div class="head">
        <div>
            <img src="{{ asset('images/gesthos-logo.png') }}" alt="GestHos" style="height:38px;width:auto;display:block;margin-bottom:4px">
            <div class="muted">{{ config('gesthos.etablissement') }}</div>
        </div>
        <div style="text-align:right">
            <h1>Dossier de sortie</h1>
            <div class="muted">{{ $dossier->code_acces }} · édité le {{ now()->format('d/m/Y H:i') }}</div>
            <div style="margin-top:4px"><span class="badge">{{ $dossier->statut->label() }}</span></div>
        </div>
    </div>

    <h2>Patient</h2>
    <div class="grid">
        <div><strong>{{ $dossier->patient->name }}</strong></div>
        <div>Né(e) le {{ $dossier->patient->date_naissance?->format('d/m/Y') ?? '—' }} ({{ $dossier->patient->age() !== null ? $dossier->patient->age().' ans' : 'âge inconnu' }}) · {{ $dossier->patient->sexe === 'M' ? 'Homme' : ($dossier->patient->sexe === 'F' ? 'Femme' : '—') }}</div>
        <div>Tél. {{ $dossier->patient->telephone ?? '—' }}</div>
        <div>Assurance : {{ $dossier->patient->assuranceResume() ?? 'aucune' }}</div>
        <div>Bloc : {{ $dossier->bloc?->nom ?? '—' }}</div>
        <div>Médecin traitant : {{ $dossier->medecin ? 'Dr '.$dossier->medecin->name : '—' }}</div>
        <div>Admission : {{ $dossier->admitted_at?->format('d/m/Y H:i') ?? $dossier->created_at->format('d/m/Y H:i') }}</div>
        <div>Fin des soins : {{ $dossier->statut_medical_at?->format('d/m/Y H:i') ?? '—' }}</div>
    </div>

    <h2>Motif et symptômes</h2>
    @if($dossier->motif_admission)<p><strong>Motif :</strong> {{ $dossier->motif_admission }}</p>@endif
    <ul>@foreach($dossier->symptomes as $s)<li>{{ $s->description }} <span class="muted">({{ $s->gravite->label() }}, {{ $s->created_at->format('d/m/Y') }})</span></li>@endforeach</ul>

    @if($dossier->observationsMedicales->count() > 1)
        <h2>Diagnostics et observations — suivi chronologique</h2>
        <table><thead><tr><th style="width:18%">Date</th><th>Observations</th><th style="width:32%">Diagnostic</th></tr></thead>
        <tbody>@foreach($dossier->observationsMedicales->sortBy('date_observation') as $o)
            <tr><td>{{ $o->date_observation->format('d/m/Y H:i') }}@if($o->medecin)<br><span class="muted">Dr {{ $o->medecin->name }}</span>@endif</td>
                <td style="white-space:pre-line">{{ $o->observations ?? '—' }}</td>
                <td>{{ $o->diagnostic ?? '—' }}@if($o->code_cim)<br><span class="muted">CIM-11 {{ $o->code_cim }} {{ $o->libelle_cim }}</span>@endif</td></tr>
        @endforeach</tbody></table>
    @elseif($dossier->diagnostic || $dossier->observations)
        <h2>Diagnostic et observations</h2>
        @php $o1 = $dossier->observationsMedicales->first(); @endphp
        @if($o1)<p class="muted">Observation du {{ $o1->date_observation->format('d/m/Y à H:i') }}</p>@endif
        @if($dossier->diagnostic)<p><strong>Diagnostic :</strong> {{ $dossier->diagnostic }}@if($dossier->code_cim) — CIM-11 <strong>{{ $dossier->code_cim }}</strong> {{ $dossier->libelle_cim }}@endif</p>@endif
        @if($dossier->observations)<div class="box">{{ $dossier->observations }}</div>@endif
    @endif

    @if($dossier->compte_rendu)
        <h2>Compte-rendu de sortie</h2>
        <div class="box">{{ $dossier->compte_rendu }}</div>
        @if($dossier->consignes_sortie)<p><strong>Consignes :</strong> {{ $dossier->consignes_sortie }}</p>@endif
        @if($dossier->prochain_rdv)<p><strong>Prochain rendez-vous :</strong> {{ $dossier->prochain_rdv->format('d/m/Y à H:i') }}</p>@endif
    @endif

    @if($dossier->ordonnances->isNotEmpty())
        <h2>Ordonnance(s)</h2>
        @foreach($dossier->ordonnances as $ord)
            <p class="muted">Ordonnance #{{ $ord->id }} du {{ $ord->created_at->format('d/m/Y') }} — Dr {{ $ord->medecin?->name }} — {{ $ord->statutLabel() }}</p>
            <table><thead><tr><th>Médicament</th><th>Posologie</th><th>Durée</th><th>Qté</th></tr></thead>
            <tbody>@foreach($ord->lignes as $l)<tr><td>{{ $l->medicament->libelle() }}</td><td>{{ $l->posologie }}</td><td>{{ $l->duree }}</td><td>{{ $l->quantite }}</td></tr>@endforeach</tbody></table>
            @if($ord->notes)<p class="muted">{{ $ord->notes }}</p>@endif
        @endforeach
    @endif

    @if($dossier->examens->isNotEmpty())
        <h2>Examens</h2>
        <table><thead><tr><th>Examen</th><th>Type</th><th>Statut</th><th>Résultat</th></tr></thead>
        <tbody>@foreach($dossier->examens as $ex)<tr><td>{{ $ex->libelle }}</td><td>{{ $ex->typeLabel() }}</td><td>{{ $ex->statutLabel() }}</td><td>{{ $ex->resultat ?? '—' }}</td></tr>@endforeach</tbody></table>
    @endif

    @php $fmtF = fn ($n) => number_format((float) $n, 0, ',', ' '); $devise = config('gesthos.devise'); @endphp
    <h2>Facturation</h2>
    @if($situation['factures']->isEmpty())
        <p class="muted">Aucune facture n'a encore été établie pour ce dossier.</p>
    @endif
    @foreach($situation['factures'] as $f)
        <p><strong>Facture {{ $f->numero }}</strong> — émise le {{ $f->emise_at?->format('d/m/Y à H:i') }} — {{ $f->statutLabel() }} — assurance : {{ $f->assuranceLibelle() }}</p>
        @php $lots = $f->lots(); $assureeF = $f->assurance_nom || (float) $f->part_assurance > 0; $cols = $assureeF ? 6 : 4; @endphp
        <table><thead><tr><th>Acte</th><th>Qté</th><th>P.U.</th><th style="text-align:right">Montant</th>@if($assureeF)<th style="text-align:right">Assurance</th><th style="text-align:right">Patient</th>@endif</tr></thead>
        <tbody>
            @foreach($lots as $lot)
                @if($lots->count() > 1)
                    @php $pl = \App\Services\FacturationService::partsDuLot($lot); @endphp
                    <tr><td colspan="{{ $cols }}" style="background:{{ $loop->first ? '#f8fafc' : '#fffbeb' }};font-weight:700;font-size:11px">{{ $loop->first ? 'Facture initiale' : 'Nouveaux actes' }} du {{ ($lot->first()->ajoutee_at ?? $f->emise_at)->format('d/m/Y à H:i') }} : {{ $fmtF($pl['montant']) }} {{ $devise }}@if($assureeF), dont assurance {{ $fmtF($pl['assurance']) }} et patient {{ $fmtF($pl['patient']) }}@endif</td></tr>
                @endif
                @foreach($lot as $l)<tr><td>{{ $l->libelle }}</td><td>{{ $l->quantite }}</td><td>{{ $fmtF($l->prix_unitaire) }}</td><td style="text-align:right">{{ $fmtF($l->montant) }}</td>@if($assureeF)<td style="text-align:right">{{ $l->taux_assurance === 0 && $l->categorieAssurance() === 'medicament' && $f->assurance_nom ? 'non remboursé' : $fmtF($l->part_assurance).($l->taux_assurance !== null ? ' ('.$l->taux_assurance.' %)' : '') }}</td><td style="text-align:right">{{ $fmtF($l->partPatient()) }}</td>@endif</tr>@endforeach
            @endforeach
            <tr><td colspan="{{ $cols - 1 }}" style="text-align:right"><strong>Total</strong></td><td style="text-align:right"><strong>{{ $fmtF($f->total) }} {{ $devise }}</strong></td></tr>
            <tr><td colspan="{{ $cols - 1 }}" style="text-align:right">Part assurance</td><td style="text-align:right">{{ $fmtF($f->part_assurance) }}</td></tr>
            <tr><td colspan="{{ $cols - 1 }}" style="text-align:right"><strong>Reste à charge du patient</strong></td><td style="text-align:right"><strong>{{ $fmtF($f->reste_a_charge) }}</strong></td></tr>
            <tr><td colspan="{{ $cols - 1 }}" style="text-align:right">Payé</td><td style="text-align:right">{{ $fmtF($f->montant_paye) }}</td></tr>
            <tr><td colspan="{{ $cols - 1 }}" style="text-align:right"><strong>Reste à payer</strong></td><td style="text-align:right"><strong>{{ $fmtF($f->resteDu()) }} {{ $devise }}</strong></td></tr>
        </tbody></table>
        @if($f->evenements->isNotEmpty())
            <p class="muted" style="margin:10px 0 4px">Historique (horodaté)</p>
            <table><thead><tr><th>Date</th><th>Opération</th><th style="text-align:right">Montant</th><th style="text-align:right">Total</th><th style="text-align:right">Payé</th><th style="text-align:right">Reste</th></tr></thead>
            <tbody>@foreach($f->evenements as $e)<tr><td>{{ $e->created_at->format('d/m/Y H:i') }}</td><td>{{ $e->libelle }}</td><td style="text-align:right">{{ $e->type === 'paiement' ? '− ' : ($e->type === 'assurance' ? '' : '+ ') }}{{ $fmtF($e->montant) }}</td><td style="text-align:right">{{ $fmtF($e->total_apres) }}</td><td style="text-align:right">{{ $fmtF($e->paye_apres) }}</td><td style="text-align:right">{{ $fmtF($e->reste_du_apres) }}</td></tr>@endforeach</tbody></table>
        @endif
    @endforeach
    @if($situation['bloque'])
        <div class="box" style="margin-top:10px;border-color:#fca5a5;background:#fef2f2;color:#991b1b;white-space:normal">
            <strong>Situation non soldée.</strong>
            @if($situation['impayees']->isNotEmpty()) Reste à payer : <strong>{{ $fmtF($situation['reste']) }} {{ $devise }}</strong> ({{ $situation['impayees']->pluck('numero')->implode(', ') }}).@endif
            @if($situation['non_factures'] !== []) Actes pas encore facturés : {{ collect($situation['non_factures'])->map(fn ($l) => $l['libelle'].' × '.$l['quantite'])->implode(', ') }}.@endif
        </div>
    @elseif($situation['factures']->isNotEmpty())
        <p style="margin-top:8px"><strong>Toutes les factures sont soldées.</strong></p>
    @endif

    @if($dossier->statutMedicalFinal())
        <h2>Signatures</h2>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-top:10px;align-items:start;">
            <x-signature :document="$dossier" role="medecin" />
            <x-signature :document="$dossier" role="patient" />
            <x-signature :document="$dossier" role="secretariat" />
        </div>
    @endif

    <div class="foot"><span>Document généré par GestHos — journal d'activité horodaté disponible à la direction.</span><span>{{ $dossier->code_acces }}</span></div>
</body>
</html>
