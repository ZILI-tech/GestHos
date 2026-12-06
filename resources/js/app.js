import Alpine from 'alpinejs';
import QRCode from 'qrcode';

window.Alpine = Alpine;

/**
 * Dictée vocale (cahier des charges §6.2) : s'appuie sur l'API Web Speech du navigateur.
 * Usage : <div x-data="dictee('#id-du-textarea')"> ... <button @click="toggle()">
 */
Alpine.data('dictee', (target, lang = 'fr-FR') => ({
    actif: false,
    supporte: typeof window !== 'undefined' && ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window),
    rec: null,
    interim: '',

    toggle() {
        if (!this.supporte) {
            alert('La dictée vocale n\'est pas prise en charge par ce navigateur. Utilisez Chrome ou Edge.');
            return;
        }
        this.actif ? this.stop() : this.start();
    },

    start() {
        const Ctor = window.SpeechRecognition || window.webkitSpeechRecognition;
        this.rec = new Ctor();
        this.rec.lang = lang;
        this.rec.continuous = true;
        this.rec.interimResults = true;
        const el = document.querySelector(target);
        const base = el ? el.value : '';
        let final = '';

        this.rec.onresult = (e) => {
            let interim = '';
            final = '';
            for (let i = 0; i < e.results.length; i++) {
                const t = e.results[i][0].transcript;
                if (e.results[i].isFinal) final += t + ' ';
                else interim += t;
            }
            this.interim = interim;
            if (el) {
                el.value = (base + (base && !base.endsWith(' ') ? ' ' : '') + final + interim).trimStart();
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }
        };
        this.rec.onend = () => { this.actif = false; this.interim = ''; };
        this.rec.onerror = () => { this.actif = false; };
        this.rec.start();
        this.actif = true;
    },

    stop() {
        this.rec?.stop();
        this.actif = false;
    },
}));

/**
 * QR code du pass patient : <canvas x-data="qr('PAT-XXXX')">
 */
Alpine.data('qr', (texte) => ({
    init() {
        QRCode.toCanvas(this.$el, texte, { width: 220, margin: 1, color: { dark: '#0f172a', light: '#ffffff' } }).catch(() => {});
    },
}));

/**
 * Son des notifications : carillon synthétisé avec la Web Audio API (aucun fichier audio à charger).
 * Les navigateurs n'autorisent le son qu'après une interaction de l'utilisateur avec la page :
 * le contexte audio est donc (re)débloqué au premier clic ou à la première touche.
 */
const Son = {
    ctx: null,
    debloquer() {
        try {
            if (!this.ctx) {
                const Ctor = window.AudioContext || window.webkitAudioContext;
                if (!Ctor) return;
                this.ctx = new Ctor();
            }
            if (this.ctx.state === 'suspended') this.ctx.resume().catch(() => {});
        } catch (e) { /* audio indisponible */ }
    },
    pret() {
        return !!this.ctx && this.ctx.state === 'running';
    },
    /** type : normal (2 notes), urgent (bips rapprochés), succes (arpège montant). Renvoie false si le son est bloqué. */
    jouer(type = 'normal') {
        this.debloquer();
        if (!this.pret()) return false;
        const partitions = {
            normal: [[784, 0, 0.18], [1175, 0.17, 0.35]],
            succes: [[659, 0, 0.15], [880, 0.14, 0.15], [1319, 0.28, 0.4]],
            urgent: [[988, 0, 0.12], [988, 0.17, 0.12], [988, 0.34, 0.12], [1319, 0.52, 0.3]],
        };
        const t0 = this.ctx.currentTime + 0.03;
        (partitions[type] || partitions.normal).forEach(([freq, debut, duree]) => {
            const osc = this.ctx.createOscillator();
            const gain = this.ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.0001, t0 + debut);
            gain.gain.exponentialRampToValueAtTime(0.3, t0 + debut + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, t0 + debut + duree);
            osc.connect(gain).connect(this.ctx.destination);
            osc.start(t0 + debut);
            osc.stop(t0 + debut + duree + 0.05);
        });
        return true;
    },
};
window.GestHosSon = Son;

/**
 * Notifications en temps réel : interroge le serveur toutes les N secondes, met à jour le compteur,
 * affiche une alerte (toast) et joue un son pour chaque nouvelle notification.
 * cfg : { url, intervalle, utilisateur, nonLues, lireUrl }
 */
Alpine.data('notificationsLive', (cfg) => ({
    nonLues: cfg.nonLues || 0,
    toasts: [],
    sonActif: true,
    sonBloque: false,
    sonEnAttente: null,
    cleVu: 'gesthos.notifications.vu.' + cfg.utilisateur,

    init() {
        try { this.sonActif = localStorage.getItem('gesthos.son') !== 'off'; } catch (e) { this.sonActif = true; }
        const deblocage = () => {
            Son.debloquer();
            setTimeout(() => {
                if (Son.pret()) {
                    this.sonBloque = false;
                    // Son d'une notification arrivée avant la première interaction (si récente)
                    if (this.sonEnAttente && Date.now() - this.sonEnAttente.quand < 120000 && this.sonActif) Son.jouer(this.sonEnAttente.type);
                    this.sonEnAttente = null;
                }
            }, 60);
        };
        window.addEventListener('pointerdown', deblocage, { passive: true });
        window.addEventListener('keydown', deblocage, { passive: true });

        this.verifier();
        setInterval(() => this.verifier(), Math.max(5, cfg.intervalle || 15) * 1000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) this.verifier(); });
    },

    dernierVu() {
        try { return parseInt(localStorage.getItem(this.cleVu) || '0', 10) || 0; } catch (e) { return 0; }
    },

    marquerVu(ts) {
        try { localStorage.setItem(this.cleVu, String(ts)); } catch (e) { /* stockage indisponible */ }
    },

    async verifier() {
        try {
            const r = await fetch(cfg.url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!r.ok) return;
            const d = await r.json();
            this.nonLues = d.non_lues;
            const vu = this.dernierVu();
            const nouvelles = (d.recentes || []).filter((n) => n.ts > vu);
            if (!nouvelles.length) return;
            this.marquerVu(Math.max(...d.recentes.map((n) => n.ts)));
            nouvelles.slice(0, 3).reverse().forEach((n) => this.afficher(n));
            const type = nouvelles.some((n) => n.niveau === 'danger') ? 'urgent' : (nouvelles.some((n) => n.niveau === 'success') ? 'succes' : 'normal');
            this.sonner(type);
            this.notifierBureau(nouvelles[0]);
        } catch (e) { /* hors ligne : nouvel essai au prochain intervalle */ }
    },

    sonner(type) {
        if (!this.sonActif) return;
        if (!Son.jouer(type)) {
            this.sonBloque = true;
            this.sonEnAttente = { type, quand: Date.now() };
        }
    },

    afficher(n) {
        const toast = { ...n, cle: n.id + '-' + Date.now() };
        this.toasts.push(toast);
        setTimeout(() => this.fermer(toast.cle), n.niveau === 'danger' ? 30000 : 12000);
    },

    fermer(cle) {
        this.toasts = this.toasts.filter((t) => t.cle !== cle);
    },

    /** Ouvre la notification (marquée comme lue côté serveur puis redirection vers la page concernée). */
    ouvrir(n) {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = cfg.lireUrl.replace('__ID__', n.id);
        const t = document.createElement('input');
        t.type = 'hidden';
        t.name = '_token';
        t.value = document.querySelector('meta[name="csrf-token"]')?.content || '';
        f.appendChild(t);
        document.body.appendChild(f);
        f.submit();
    },

    basculerSon() {
        this.sonActif = !this.sonActif;
        try { localStorage.setItem('gesthos.son', this.sonActif ? 'on' : 'off'); } catch (e) { /* ignoré */ }
        if (this.sonActif) {
            Son.debloquer();
            setTimeout(() => { this.sonBloque = !Son.jouer('normal'); }, 80);
            if ('Notification' in window && Notification.permission === 'default' && window.isSecureContext) Notification.requestPermission().catch(() => {});
        }
    },

    /** Notification du système (Windows / macOS) quand l'onglet n'est pas au premier plan (HTTPS requis). */
    notifierBureau(n) {
        try {
            if (!document.hidden || !('Notification' in window) || Notification.permission !== 'granted') return;
            const notif = new Notification(n.titre, { body: n.message, tag: 'gesthos-' + n.id, silent: !this.sonActif });
            notif.onclick = () => { window.focus(); this.ouvrir(n); };
        } catch (e) { /* non pris en charge */ }
    },

    couleur(niveau) {
        return { danger: 'bg-red-500', warning: 'bg-amber-500', success: 'bg-emerald-500' }[niveau] || 'bg-sky-500';
    },
}));

/**
 * Grille salariale : suggestion de l'IA à partir des paramètres saisis dans le formulaire de l'employé.
 * Usage : <form x-data="suggestionIa('/admin/salaires/12/suggestion')"> … <button @click="suggerer()">
 */
Alpine.data('suggestionIa', (url) => ({
    chargement: false,
    resultat: null,
    erreur: null,
    source: 'manuel',

    async suggerer() {
        this.chargement = true;
        this.erreur = null;
        const donnees = new FormData(this.$root);
        donnees.delete('_method'); // le formulaire est en PATCH, la suggestion en POST
        try {
            const r = await fetch(url, {
                method: 'POST',
                body: donnees,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            });
            const d = await r.json();
            if (!r.ok) throw new Error(d.message || 'Paramètres invalides.');
            this.resultat = d;
        } catch (e) {
            this.erreur = e.message || 'Suggestion indisponible.';
        }
        this.chargement = false;
    },

    appliquer() {
        if (!this.resultat) return;
        const champ = this.$root.querySelector('[name="salaire_base"]');
        if (champ) { champ.value = this.resultat.montant; champ.dispatchEvent(new Event('input', { bubbles: true })); }
        this.source = 'ia';
    },

    appliquerPrimeGarde() {
        if (!this.resultat) return;
        const champ = this.$root.querySelector('[name="prime_garde_unitaire"]');
        if (champ) { champ.value = this.resultat.prime_garde; champ.dispatchEvent(new Event('input', { bubbles: true })); }
    },

    fmt(n) {
        return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(Math.round(n || 0));
    },
}));

/** Horloge temps réel de l'en-tête. */
/**
 * Observations et diagnostics datés : petit calendrier du mois (jours avec observation marqués), choix de la date,
 * chargement d'une observation existante pour la corriger (« charger(id) »).
 */
Alpine.data('observationsDatees', (cfg) => ({
    entrees: cfg.entrees || [],
    date: cfg.date,
    edition: cfg.edition || null,
    mois: null,
    init() {
        const d = this.date ? new Date(this.date) : new Date();
        this.mois = new Date(d.getFullYear(), d.getMonth(), 1);
        window.addEventListener('observation-charger', (e) => this.charger(e.detail));
    },
    cle(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); },
    jourChoisi() { return (this.date || '').slice(0, 10); },
    titreMois() { return this.mois.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }); },
    moisPrecedent() { this.mois = new Date(this.mois.getFullYear(), this.mois.getMonth() - 1, 1); },
    moisSuivant() { this.mois = new Date(this.mois.getFullYear(), this.mois.getMonth() + 1, 1); },
    cases() {
        const debut = (this.mois.getDay() + 6) % 7; // lundi en premier
        const nb = new Date(this.mois.getFullYear(), this.mois.getMonth() + 1, 0).getDate();
        const jours = new Set(this.entrees.map((e) => e.jour));
        const auj = this.cle(new Date());
        const res = [];
        for (let i = 0; i < debut; i++) res.push({ jour: null, n: '' });
        for (let n = 1; n <= nb; n++) {
            const j = this.cle(new Date(this.mois.getFullYear(), this.mois.getMonth(), n));
            res.push({ jour: j, n, obs: jours.has(j), aujourdhui: j === auj });
        }
        return res;
    },
    choisirJour(jour) {
        const heure = (this.date || '').slice(11, 16) || new Date().toTimeString().slice(0, 5);
        this.date = jour + 'T' + heure;
    },
    entreesDuJour() { return this.entrees.filter((e) => e.jour === this.jourChoisi()); },
    libelleEdition() { const e = this.entrees.find((x) => x.id === Number(this.edition)); return e ? e.libelle : ''; },
    remplir(obs, diag, code, libelle) {
        const o = this.$root.querySelector('#observations'), d = this.$root.querySelector('#diagnostic');
        o.value = obs || ''; d.value = diag || '';
        o.dispatchEvent(new Event('input', { bubbles: true })); d.dispatchEvent(new Event('input', { bubbles: true }));
        window.dispatchEvent(new CustomEvent('cim-charger', { detail: { code: code || '', libelle: libelle || '' } }));
    },
    charger(id) {
        const e = this.entrees.find((x) => x.id === Number(id));
        if (!e) return;
        this.edition = e.id;
        this.date = e.date;
        this.mois = new Date(Number(e.jour.slice(0, 4)), Number(e.jour.slice(5, 7)) - 1, 1);
        this.remplir(e.observations, e.diagnostic, e.code_cim, e.libelle_cim);
        this.$root.scrollIntoView({ behavior: 'smooth', block: 'start' });
    },
    nouvelle() {
        this.edition = null;
        const n = new Date();
        this.date = this.cle(n) + 'T' + n.toTimeString().slice(0, 5);
        this.remplir('', '', '', '');
    },
}));

Alpine.data('horloge', () => ({
    now: new Date(),
    init() { setInterval(() => (this.now = new Date()), 1000); },
    get heure() { return this.now.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', second: '2-digit' }); },
    // « Dimanche 22 novembre 2026 » : majuscule au seul premier mot (le mois reste en minuscules en français)
    get date() {
        const d = this.now.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        return d.charAt(0).toUpperCase() + d.slice(1);
    },
}));

/**
 * Brouillons du dossier médecin. Chaque carte (observations, prescription, demande d'examen, statut, constantes,
 * transfert) est un formulaire distinct : en enregistrer une recharge la page. La saisie en cours des autres cartes est
 * donc gardée dans le stockage de l'onglet (sessionStorage, effacé à la fermeture de l'onglet et à la déconnexion) puis
 * remise en place au rechargement. Une carte enregistrée avec succès efface son brouillon ; si l'enregistrement est
 * refusé (champ manquant…), sa saisie est remise en place elle aussi.
 * Balises : <div data-brouillons="préfixe" data-erreurs data-succes> et <form data-brouillon="clé" data-brouillon-nom="…">.
 */
const Brouillons = {
    prefixe: 'gesthos.brouillon.',
    dureeMax: 12 * 3600 * 1000,
    suspendu: false,

    stockage() {
        try { return window.sessionStorage; } catch (e) { return null; }
    },
    lire(cle) {
        try {
            const b = JSON.parse(this.stockage()?.getItem(cle) ?? 'null');
            return b && Date.now() - b.t < this.dureeMax ? b : null;
        } catch (e) { return null; }
    },
    ecrire(cle, b) {
        try { this.stockage()?.setItem(cle, JSON.stringify(b)); } catch (e) { /* stockage plein ou interdit */ }
    },
    effacer(cle) {
        try { this.stockage()?.removeItem(cle); } catch (e) { /* rien */ }
    },
    effacerTout(debut) {
        const s = this.stockage();
        if (!s) return;
        try { Object.keys(s).filter((k) => k.startsWith(debut)).forEach((k) => s.removeItem(k)); } catch (e) { /* rien */ }
    },

    /** Champs mémorisés : ni boutons, ni champs cachés (jeton, méthode), ni fichiers, ni champs désactivés. */
    champs(form) {
        return [...form.elements].filter((el) => el.name && !el.disabled && !['hidden', 'submit', 'button', 'reset', 'file', 'image'].includes(el.type));
    },
    instantane(form) {
        const v = {};
        for (const el of this.champs(form)) {
            if (el.type === 'radio') { if (el.checked) v[el.name] = el.value; } else if (el.type === 'checkbox') v[el.name] = el.checked;
            else v[el.name] = el.value;
        }
        return v;
    },
    sauver(form, cle, soumis = false) {
        if (this.suspendu) return;
        const v = this.instantane(form);
        const ancien = this.lire(cle);
        // « garde » : saisie d'une carte dont l'enregistrement a été refusé ; la page l'affiche, mais elle n'est
        // toujours pas enregistrée, on la conserve donc jusqu'à un enregistrement réussi
        if (JSON.stringify(v) === form._brouillonInitial && !soumis && !ancien?.garde) {
            this.effacer(cle); // rien de nouveau par rapport à ce qui est enregistré
            return;
        }
        this.ecrire(cle, { t: Date.now(), soumis, garde: Boolean(ancien?.garde), v });
    },
    signaler(el) {
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    },
    async restaurer(form, v) {
        const donnees = window.Alpine && form._x_dataStack ? window.Alpine.$data(form) : null;
        // Prescription : recréer d'abord autant de lignes qu'il y en avait
        const indices = Object.keys(v).map((n) => n.match(/^lignes\[(\d+)\]/)).filter(Boolean).map((m) => Number(m[1]));
        if (indices.length && donnees && Array.isArray(donnees.lignes)) {
            donnees.lignes = Array.from({ length: Math.max(...indices) + 1 }, () => ({}));
            await window.Alpine.nextTick();
        }
        if (donnees && form.dataset.brouillonOuvrir) donnees[form.dataset.brouillonOuvrir] = true;
        // 1) listes et boutons radio qui pilotent l'affichage (type d'examen, statut du patient), 2) le reste
        for (const el of this.champs(form)) {
            if (!(el.name in v)) continue;
            if (el.type === 'radio') { if (el.value === v[el.name] && !el.checked) { el.checked = true; this.signaler(el); } } else if (el.tagName === 'SELECT' && el.value !== v[el.name]) { el.value = v[el.name]; this.signaler(el); }
        }
        if (window.Alpine) await window.Alpine.nextTick();
        for (const el of this.champs(form)) {
            if (!(el.name in v) || el.type === 'radio' || el.tagName === 'SELECT') continue;
            if (el.type === 'checkbox') { if (el.checked !== v[el.name]) { el.checked = v[el.name]; this.signaler(el); } } else if (el.value !== v[el.name]) { el.value = v[el.name]; this.signaler(el); }
        }
    },

    async init() {
        const racine = document.querySelector('[data-brouillons]');
        const formulaires = [...document.querySelectorAll('form[data-brouillon]')];
        if (!racine || !formulaires.length || !this.stockage()) return;
        const base = racine.dataset.brouillons;
        const erreurs = racine.dataset.erreurs === '1';
        const succes = racine.dataset.succes === '1';
        const cleDe = (form) => base + form.dataset.brouillon;
        const presentes = new Set(formulaires.map(cleDe));
        const restaures = [];

        // Brouillons de cartes qui ne s'affichent plus (dossier clos, lit déjà attribué…) : sans objet
        try { Object.keys(this.stockage()).filter((k) => k.startsWith(base) && !presentes.has(k)).forEach((k) => this.effacer(k)); } catch (e) { /* rien */ }

        for (const form of formulaires) {
            const cle = cleDe(form);
            form._brouillonInitial = JSON.stringify(this.instantane(form));
            const b = this.lire(cle);
            if (b && b.soumis && succes && !erreurs) {
                this.effacer(cle); // carte enregistrée avec succès
            } else if (b) {
                await this.restaurer(form, b.v);
                this.ecrire(cle, { ...b, soumis: false, garde: Boolean(b.garde || (b.soumis && erreurs)) });
                if (JSON.stringify(this.instantane(form)) !== form._brouillonInitial) restaures.push(form.dataset.brouillonNom || form.dataset.brouillon);
            }
            let minuteur = null;
            form.addEventListener('input', () => { clearTimeout(minuteur); minuteur = setTimeout(() => this.sauver(form, cle), 300); });
            form.addEventListener('change', () => this.sauver(form, cle));
            form.addEventListener('submit', () => {
                // Avant le rechargement : on garde la saisie de toutes les cartes, celle-ci marquée « envoyée »
                formulaires.forEach((f) => this.sauver(f, cleDe(f), f === form));
            });
        }
        window.addEventListener('pagehide', () => formulaires.forEach((f) => { const b = this.lire(cleDe(f)); if (!b?.soumis) this.sauver(f, cleDe(f)); }));

        const notice = document.querySelector('[data-brouillon-notice]');
        if (notice && restaures.length) {
            notice.querySelector('[data-brouillon-liste]').textContent = restaures.join(', ');
            notice.style.display = ''; // la classe « flex » reprend la main
            notice.querySelector('[data-brouillon-effacer]')?.addEventListener('click', () => {
                this.suspendu = true;
                this.effacerTout(base);
                window.location.reload();
            });
        }
    },
};

document.addEventListener('alpine:initialized', () => { Brouillons.init(); });
// Déconnexion : aucun brouillon ne reste dans l'onglet
document.addEventListener('submit', (e) => {
    if (e.target instanceof HTMLFormElement && /logout/.test(e.target.getAttribute('action') || '')) {
        Brouillons.suspendu = true;
        Brouillons.effacerTout(Brouillons.prefixe);
    }
}, true);

Alpine.start();
