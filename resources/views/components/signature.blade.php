@props(['document', 'role'])
{{-- Emplacement de signature d'un document : signature apposée (image, nom, date, code de vérification),
     zone de signature à l'écran pour la personne autorisée, ou ligne vide à signer à la main sur l'imprimé. --}}
@php
    $def = $document->rolesSignature()[$role] ?? ['libelle' => $role, 'nom' => ''];
    $sig = $document->signature($role);
    $moi = auth()->user();
    $peut = ! $sig && $moi && $document->autorisationSignature($moi, $role) === true;
    $pourAutrui = $role === 'patient';
    $cle = \App\Services\SignatureService::cle($document);
    $memorisee = $peut && ! $pourAutrui && filled($moi->signature_image);
@endphp
@once
<style>
    .sig-bloc { break-inside: avoid; font-size: 11px; color: #475569; }
    .sig-bloc .sig-libelle { font-weight: 600; color: #334155; }
    .sig-bloc .sig-img { display: block; height: 64px; max-width: 100%; margin: 6px 0 2px; object-fit: contain; object-position: left center; }
    .sig-bloc .sig-vide { height: 64px; }
    .sig-bloc .sig-nom { border-top: 1px solid #94a3b8; padding-top: 4px; color: #0f172a; font-weight: 600; }
    .sig-bloc .sig-meta { margin-top: 2px; font-size: 9.5px; color: #64748b; }
    .sig-bloc .sig-pad { margin: 6px 0; padding: 8px; border: 1px dashed #94a3b8; border-radius: 10px; background: #f8fafc; }
    .sig-bloc canvas { display: block; width: 100%; height: 110px; background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; touch-action: none; cursor: crosshair; }
    .sig-bloc .sig-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; align-items: center; }
    .sig-bloc .sig-actions button { padding: 5px 10px; border-radius: 7px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-size: 11px; font-weight: 700; cursor: pointer; }
    .sig-bloc .sig-actions button.sig-ok { background: #0f172a; border-color: #0f172a; color: #fff; }
    .sig-bloc .sig-actions label { display: flex; gap: 4px; align-items: center; font-size: 10.5px; }
    .sig-bloc .sig-champ { width: 100%; box-sizing: border-box; margin-bottom: 6px; padding: 5px 8px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 12px; }
    .sig-bloc .sig-aide { font-size: 10px; color: #64748b; margin-bottom: 4px; }
    .sig-bloc .sig-erreur { margin-top: 4px; color: #be123c; font-weight: 600; }
    @media print { .sig-bloc .sig-pad, .sig-bloc .sig-erreur { display: none !important; } .sig-bloc .sig-vide.sig-ecran { display: block !important; } }
    @media screen { .sig-bloc .sig-vide.sig-ecran { display: none; } }
</style>
<script>
    // Tracé de la signature au doigt, au stylet ou à la souris
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('form.sig-pad').forEach((form) => {
            const canvas = form.querySelector('canvas'), ctx = canvas.getContext('2d'), champ = form.querySelector('input[name=image]');
            const erreur = form.querySelector('.sig-erreur-js');
            let vide = true, trace = false, dernier = null;
            const ajuster = () => {
                const r = canvas.getBoundingClientRect(), dpr = Math.min(window.devicePixelRatio || 1, 2);
                canvas.width = Math.round(r.width * dpr); canvas.height = Math.round(r.height * dpr);
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0); ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0f172a';
                vide = true;
            };
            ajuster();
            const point = (e) => { const r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; };
            canvas.addEventListener('pointerdown', (e) => { trace = true; dernier = point(e); canvas.setPointerCapture(e.pointerId); ctx.beginPath(); ctx.arc(dernier.x, dernier.y, 1.1, 0, Math.PI * 2); ctx.fillStyle = '#0f172a'; ctx.fill(); vide = false; });
            canvas.addEventListener('pointermove', (e) => { if (!trace) return; const p = point(e); ctx.beginPath(); ctx.moveTo(dernier.x, dernier.y); ctx.lineTo(p.x, p.y); ctx.stroke(); dernier = p; vide = false; });
            ['pointerup', 'pointercancel', 'pointerleave'].forEach((ev) => canvas.addEventListener(ev, () => { trace = false; }));
            form.querySelector('[data-sig-effacer]').addEventListener('click', () => { ctx.clearRect(0, 0, canvas.width, canvas.height); vide = true; });
            form.addEventListener('submit', (e) => {
                if (e.submitter && e.submitter.name === 'enregistree') return; // signature mémorisée
                if (vide) { e.preventDefault(); erreur.textContent = 'Tracez votre signature dans le cadre avant de valider.'; return; }
                if (!confirm('Signer ce document ? La signature est définitive.')) { e.preventDefault(); return; }
                champ.value = canvas.toDataURL('image/png');
            });
        });
    });
</script>
@endonce
<div class="sig-bloc">
    <div class="sig-libelle">{{ $def['libelle'] }}</div>
    @if($sig)
        <img class="sig-img" src="{{ $sig->image }}" alt="Signature de {{ $sig->signataire_nom }}">
        <div class="sig-nom">{{ $sig->signataire_nom }}</div>
        <div class="sig-meta">Signé électroniquement le {{ $sig->signe_at->format('d/m/Y à H:i') }}@if($sig->role === 'patient' && $sig->user) · recueilli par {{ $sig->user->name }}@endif · code {{ $sig->code() }}</div>
    @else
        @if($peut)
            <form method="POST" action="{{ route('signatures.store', [$cle, $document->getKey(), $role]) }}" class="sig-pad">
                @csrf
                <input type="hidden" name="image" value="">
                @if($pourAutrui)
                    <div class="sig-aide">Faites signer la personne sur cet écran.</div>
                    <input type="text" name="nom" value="{{ old('nom', $def['nom']) }}" maxlength="150" class="sig-champ" placeholder="Nom de la personne qui signe" required>
                @else
                    <div class="sig-aide">Signez dans le cadre (souris, doigt ou stylet).</div>
                @endif
                <canvas aria-label="Zone de signature"></canvas>
                <div class="sig-actions">
                    <button type="button" data-sig-effacer>Effacer</button>
                    <button type="submit" class="sig-ok">Signer</button>
                    @if($memorisee)<button type="submit" name="enregistree" value="1" onclick="return confirm('Signer avec votre signature mémorisée ? La signature est définitive.')">Utiliser ma signature mémorisée</button>@endif
                    @unless($pourAutrui)<label><input type="checkbox" name="memoriser" value="1"> Mémoriser</label>@endunless
                </div>
                <div class="sig-erreur sig-erreur-js"></div>
            </form>
            <div class="sig-vide sig-ecran"></div>
        @else
            <div class="sig-vide"></div>
        @endif
        <div class="sig-nom">{{ $def['nom'] ?: ' ' }}</div>
        @error('signature_'.$role)<div class="sig-erreur">{{ $message }}</div>@enderror
    @endif
</div>
