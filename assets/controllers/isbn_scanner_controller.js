/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';

/*
 * Scan des codes-barres de livres (Mes livres › Ajouter un livre, amélioré le 10/12/2026).
 * - Mode « single » : bouton caméra à côté de la recherche ; un scan remplit le champ et lance la fiche immédiatement.
 * - Mode « bulk » : scan en rafale avec cartes visuelles en direct (/mes-livres/apercu-isbn/{isbn}) : couverture,
 *   titre, auteur, détection de doublon et bouton pour retirer un scan avant l'ajout.
 * - Flux HD (1280×720), torche si disponible, bip Web Audio discret + flash visuel sur le viseur (utile sur iPhone).
 * - BarcodeDetector natif quand disponible, sinon ZXing hébergé localement. L'image reste sur l'appareil.
 */
export default class extends Controller {
    static targets = ['start', 'camera', 'video', 'aim', 'torch', 'status', 'list', 'cards', 'verifyBtn', 'submit', 'unsupported', 'query', 'searchForm'];
    static values = {
        mode: { type: String, default: 'bulk' },
        previewUrl: { type: String, default: '' },
        // Textes modifiables dans Admin › Textes du site, passés par la page (t()) ; {n}, {isbn}… remplacés ici
        labels: { type: Object, default: {} },
    };

    static defaults = {
        refusee: 'La caméra est refusée. Autorisez-la dans les réglages du navigateur, ou tapez le numéro ISBN.',
        panne: 'La caméra ne démarre pas. Tapez le numéro ISBN à la main.',
        viser: 'Placez le code-barres au dos du livre dans le cadre.',
        torche_on: 'Allumer la torche',
        torche_off: 'Éteindre la torche',
        lu_seul: 'Code lu : {isbn}. Recherche en cours…',
        deja_pile: '{isbn} est déjà dans la pile.',
        lu_pile: 'Code lu ({isbn}). Recherche du titre… Livre suivant !',
        rien: 'Tapez, collez ou scannez au moins un numéro ISBN.',
        verif: 'Vérification de {n} numéro(s) en cours…',
        verif_fin: 'Vérification terminée : {ok} prêt(s) à ajouter, {absent} non trouvé(s).',
        cocher: 'Ajouter {titre}',
        recherche: 'Recherche en cours…',
        deja: 'Déjà dans votre bibliothèque',
        ouvrir: 'Ouvrir',
        trouve: 'Trouvé',
        limite: 'Pas encore vérifié : il sera cherché de nouveau au moment de l\'ajout',
        absent: 'Non trouvé dans Open Library, la BnF ni Google Books : à saisir à la main',
        a_la_main: 'Saisir à la main',
        retirer: 'Retirer {isbn}',
        bouton: 'Confirmer et ajouter',
        bouton_un: 'Confirmer et ajouter ce livre',
        bouton_n: 'Confirmer et ajouter ces {n} livres',
    };

    l(key, vars = {}) {
        const text = this.labelsValue[key] || this.constructor.defaults[key] || key;
        return text.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m));
    }

    connect() {
        this.supported = !!navigator.mediaDevices?.getUserMedia;
        if (this.hasStartTarget) this.startTarget.hidden = !this.supported;
        if (this.hasUnsupportedTarget) this.unsupportedTarget.hidden = this.supported;
        this.torchOn = false;
        this.previews = new Map();
        this.unchecked = new Set();
        this.tick = 0;
        this.refresh();
        if (this.modeValue === 'bulk' && this.hasListTarget) {
            for (const isbn of this.numbers()) {
                this.fetchPreview(isbn);
            }
        }
    }

    disconnect() {
        this.stop();
    }

    async start() {
        try {
            this.read = await this.reader();
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                },
                audio: false,
            });
        } catch (e) {
            this.say(this.l(e && e.name === 'NotAllowedError' ? 'refusee' : 'panne'));
            if (this.hasCameraTarget) this.cameraTarget.hidden = false;
            return;
        }
        this.videoTarget.srcObject = this.stream;
        this.cameraTarget.hidden = false;
        if (this.hasStartTarget) this.startTarget.hidden = true;
        this.updateTorchButton();
        await this.videoTarget.play().catch(() => {});
        this.say(this.l('viser'));
        this.timer = setInterval(() => this.scan(), 260);
    }

    stop() {
        clearInterval(this.timer);
        this.timer = null;
        this.torchOn = false;
        this.stream?.getTracks().forEach((t) => t.stop());
        this.stream = null;
        if (this.hasTorchTarget) this.torchTarget.hidden = true;
        if (this.hasCameraTarget) {
            this.cameraTarget.hidden = true;
            if (this.hasStartTarget) this.startTarget.hidden = !this.supported;
        }
    }

    updateTorchButton() {
        if (!this.hasTorchTarget || !this.stream) return;
        const track = this.stream.getVideoTracks()[0];
        const caps = track?.getCapabilities?.();
        this.torchTarget.hidden = !caps?.torch;
        this.torchTarget.setAttribute('aria-pressed', this.torchOn ? 'true' : 'false');
    }

    async toggleTorch() {
        const track = this.stream?.getVideoTracks()[0];
        if (!track) return;
        this.torchOn = !this.torchOn;
        try {
            await track.applyConstraints({ advanced: [{ torch: this.torchOn }] });
            if (this.hasTorchTarget) {
                this.torchTarget.setAttribute('aria-pressed', this.torchOn ? 'true' : 'false');
                this.torchTarget.textContent = this.l(this.torchOn ? 'torche_off' : 'torche_on');
            }
        } catch (e) {
            this.torchOn = false;
        }
    }

    /** Fonction de lecture d'une image de la vidéo : lecteur du navigateur, ou ZXing à défaut. */
    async reader() {
        if ('BarcodeDetector' in window) {
            const formats = await window.BarcodeDetector.getSupportedFormats().catch(() => []);
            if (formats.includes('ean_13')) {
                const detector = new window.BarcodeDetector({ formats: ['ean_13'] });
                return async (video) => (await detector.detect(video)).map((c) => c.rawValue);
            }
        }
        const zx = await import('@zxing/library');
        const reader = new zx.MultiFormatReader();
        reader.setHints(new Map([
            [zx.DecodeHintType.POSSIBLE_FORMATS, [zx.BarcodeFormat.EAN_13]],
            [zx.DecodeHintType.TRY_HARDER, true],
        ]));
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        return async (video) => {
            const w = video.videoWidth;
            const h = video.videoHeight;
            if (!w || !h) return [];
            // Alterne bande centrale (précise) et image entière (si le livre est un peu plus loin)
            const full = (++this.tick % 3) === 0;
            const sw = full ? w : w * 0.9;
            const sh = full ? h : Math.min(h, Math.max(h * 0.45, sw * 0.42));
            const cw = Math.min(Math.round(sw), 1000);
            const ch = Math.max(1, Math.round(cw * (sh / sw)));
            canvas.width = cw;
            canvas.height = ch;
            ctx.drawImage(video, (w - sw) / 2, (h - sh) / 2, sw, sh, 0, 0, cw, ch);
            try {
                const bitmap = new zx.BinaryBitmap(new zx.HybridBinarizer(new zx.HTMLCanvasElementLuminanceSource(canvas)));
                return [reader.decodeWithState(bitmap).getText()];
            } catch (e) {
                return [];
            } finally {
                reader.reset();
            }
        };
    }

    async scan() {
        if (this.busy || !this.read || this.videoTarget.readyState < 2) return;
        this.busy = true;
        try {
            for (const code of await this.read(this.videoTarget)) {
                this.add(code);
            }
        } catch (e) { /* image illisible : on réessaie */ }
        this.busy = false;
    }

    add(raw) {
        const isbn = String(raw).replace(/\D/g, '');
        if (!this.valid(isbn) || isbn === this.last) return;
        this.last = isbn;
        this.feedback();

        if (this.modeValue === 'single') {
            this.say(this.l('lu_seul', { isbn }));
            this.stop();
            if (this.hasQueryTarget) {
                this.queryTarget.value = isbn;
                if (this.hasSearchFormTarget) {
                    this.searchFormTarget.requestSubmit();
                } else {
                    this.queryTarget.form?.requestSubmit();
                }
            }
            return;
        }

        if (this.numbers().includes(isbn)) {
            this.say(this.l('deja_pile', { isbn }));
            return;
        }
        const text = this.listTarget.value.trim();
        this.listTarget.value = (text ? text + '\n' : '') + isbn;
        this.say(this.l('lu_pile', { isbn }));
        this.refresh();
        this.fetchPreview(isbn);
    }

    /** Lance la vérification de tous les ISBN saisis ou collés avant de confirmer l'ajout (2 requêtes à la fois au plus). */
    async verify() {
        const list = this.numbers();
        if (list.length === 0) {
            this.say(this.l('rien'));
            return;
        }
        this.say(this.l('verif', { n: list.length }));
        // File bornée à 2 appels simultanés pour ménager la base de données sur hébergement mutualisé
        const queue = list.filter((isbn) => !this.previews.has(isbn) || this.previews.get(isbn)?.slow);
        const workers = Array.from({ length: Math.min(2, queue.length) }, async () => {
            while (queue.length > 0) {
                const isbn = queue.shift();
                if (isbn) await this.fetchPreview(isbn, true);
            }
        });
        await Promise.all(workers);
        const found = list.filter((i) => this.previews.get(i)?.found && !this.previews.get(i)?.duplicate).length;
        const missing = list.filter((i) => this.previews.get(i) && !this.previews.get(i).found && !this.previews.get(i).slow).length;
        this.say(this.l('verif_fin', { ok: found, absent: missing }));
        this.refresh();
    }

    /**
     * Livre envoyé à l'ajout : tout sauf ce que la personne a décoché et ce qui est déjà dans sa bibliothèque.
     * Les numéros non trouvés ou pas encore vérifiés partent aussi : le serveur les signale (« à ajouter à la main »)
     * ou les garde pour plus tard ; rien ne disparaît en silence (correction du 10/12/2026).
     */
    kept(isbn) {
        if (this.unchecked.has(isbn)) return false;
        return !this.previews.get(isbn)?.duplicate;
    }

    /** Au moment de l'envoi, la zone de texte ne garde que les livres retenus ; si aucun, rien n'est envoyé. */
    prepareSubmit(event) {
        if (!this.hasListTarget) return;
        const kept = this.numbers().filter((isbn) => this.kept(isbn));
        if (kept.length === 0) {
            event?.preventDefault();
            this.refresh();
            return;
        }
        this.listTarget.value = kept.join('\n');
    }

    async fetchPreview(isbn, retrySlow = false) {
        if (!this.previewUrlValue || !this.hasCardsTarget) return;
        if (this.previews.has(isbn) && !(retrySlow && this.previews.get(isbn)?.slow)) return;
        this.previews.set(isbn, { loading: true, isbn });
        this.renderCards();
        try {
            const url = this.previewUrlValue.replace('0000000000000', encodeURIComponent(isbn));
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (res.status >= 500) {
                this.previews.set(isbn, { loading: false, found: false, limited: true, slow: true, isbn });
            } else {
                const data = await res.json().catch(() => ({ found: false, limited: true, slow: true, isbn }));
                this.previews.set(isbn, { loading: false, isbn, ...data });
            }
        } catch (e) {
            this.previews.set(isbn, { loading: false, found: false, limited: true, slow: true, isbn });
        }
        this.renderCards();
        this.refresh();
    }

    removeIsbn(event) {
        const isbn = event.currentTarget?.dataset?.isbn;
        if (!isbn || !this.hasListTarget) return;
        const kept = this.numbers().filter((n) => n !== isbn);
        this.listTarget.value = kept.join('\n');
        this.previews.delete(isbn);
        this.unchecked.delete(isbn);
        if (this.last === isbn) this.last = null;
        this.refresh();
        this.renderCards();
    }

    openManual(isbn) {
        const input = document.getElementById('lv-isbn');
        if (input) input.value = isbn;
        window.dispatchEvent(new CustomEvent('isbn-scanner:manual', { detail: { isbn } }));
        setTimeout(() => document.getElementById('lv-title')?.focus(), 80);
    }

    renderCards() {
        if (!this.hasCardsTarget) return;
        const list = this.numbers();
        if (list.length === 0) {
            this.cardsTarget.innerHTML = '';
            this.cardsTarget.hidden = true;
            return;
        }
        this.cardsTarget.hidden = false;
        this.cardsTarget.innerHTML = '';
        for (const isbn of list) {
            const p = this.previews.get(isbn);
            const card = document.createElement('div');
            card.className = 'lv-scan-card';

            // Case à cocher pour tout livre qui partira à l'ajout (trouvé, non trouvé ou pas encore vérifié)
            if (p && !p.loading && !p.duplicate) {
                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = !this.unchecked.has(isbn);
                cb.setAttribute('aria-label', this.l('cocher', { titre: p.title || isbn }));
                cb.style.accentColor = 'var(--primary)';
                cb.addEventListener('change', () => {
                    cb.checked ? this.unchecked.delete(isbn) : this.unchecked.add(isbn);
                    this.refresh();
                });
                card.appendChild(cb);
            }

            if (p?.coverUrl) {
                const img = document.createElement('img');
                img.src = p.coverUrl;
                img.alt = '';
                img.className = 'lv-scan-card__cover';
                card.appendChild(img);
            } else {
                const ph = document.createElement('span');
                ph.className = 'lv-scan-card__cover lv-scan-card__cover--empty';
                ph.setAttribute('aria-hidden', 'true');
                card.appendChild(ph);
            }

            const body = document.createElement('div');
            body.className = 'lv-scan-card__body';
            const title = document.createElement('p');
            title.className = 'lv-scan-card__title';
            const meta = document.createElement('p');
            meta.className = 'lv-scan-card__meta';

            if (!p || p.loading) {
                title.textContent = isbn;
                meta.textContent = this.l('recherche');
            } else if (p.duplicate) {
                title.textContent = p.title || isbn;
                meta.textContent = this.l('deja');
                meta.classList.add('is-muted');
                if (p.bookUrl) {
                    const a = document.createElement('a');
                    a.href = p.bookUrl;
                    a.textContent = ' · ' + this.l('ouvrir');
                    a.style.marginLeft = '.25rem';
                    meta.appendChild(a);
                }
            } else if (p.found) {
                title.textContent = p.title;
                const info = [p.author, p.publisher, p.year, p.pages ? `${p.pages} p.` : null].filter(Boolean).join(' · ');
                meta.textContent = `${this.l('trouve')} · ${info || isbn}`;
                meta.classList.add('is-muted');
            } else if (p.limited) {
                title.textContent = isbn;
                meta.textContent = this.l('limite');
                meta.classList.add('is-warn');
            } else {
                title.textContent = isbn;
                meta.textContent = this.l('absent') + ' · ';
                meta.classList.add('is-warn');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'lv-linkbtn';
                btn.textContent = this.l('a_la_main');
                btn.addEventListener('click', () => this.openManual(isbn));
                meta.appendChild(btn);
            }

            body.appendChild(title);
            body.appendChild(meta);
            card.appendChild(body);

            const del = document.createElement('button');
            del.type = 'button';
            del.className = 'lv-scan-card__del';
            del.dataset.isbn = isbn;
            del.setAttribute('aria-label', this.l('retirer', { isbn }));
            del.textContent = '×';
            del.addEventListener('click', (e) => this.removeIsbn(e));
            card.appendChild(del);

            this.cardsTarget.appendChild(card);
        }
    }

    /** Retour visuel + bip doux (utile sur iPhone où vibrate n'existe pas). */
    feedback() {
        navigator.vibrate?.(70);
        if (this.hasAimTarget) {
            this.aimTarget.classList.add('is-hit');
            setTimeout(() => this.aimTarget.classList.remove('is-hit'), 450);
        }
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = 880;
            gain.gain.setValueAtTime(0.08, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.12);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.13);
            setTimeout(() => ctx.close().catch(() => {}), 250);
        } catch (e) { /* audio non autorisé : silencieux */ }
    }

    refresh() {
        if (!this.hasListTarget || !this.hasSubmitTarget) return;
        const all = this.numbers();
        if (this.hasVerifyBtnTarget) {
            this.verifyBtnTarget.disabled = all.length === 0;
        }
        const n = all.filter((isbn) => this.kept(isbn)).length;
        this.submitTarget.disabled = n === 0;
        this.submitTarget.textContent = n > 1 ? this.l('bouton_n', { n }) : this.l(n === 1 ? 'bouton_un' : 'bouton');
    }

    numbers() {
        if (!this.hasListTarget) return [];
        return [...new Set(
            this.listTarget.value
                .split(/[\s,;]+/)
                .map((s) => s.replace(/[^0-9Xx]/g, ''))
                .filter((s) => s.length >= 10)
        )];
    }

    valid(isbn) {
        if (!/^97[89]\d{10}$/.test(isbn)) return false;
        const sum = [...isbn.slice(0, 12)].reduce((acc, d, i) => acc + Number(d) * (i % 2 ? 3 : 1), 0);
        return (10 - (sum % 10)) % 10 === Number(isbn[12]);
    }

    say(text) {
        if (this.hasStatusTarget) this.statusTarget.textContent = text;
    }
}
