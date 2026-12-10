/* stimulusFetch: 'lazy' */
import { Controller } from '@hotwired/stimulus';

/*
 * Scan des codes-barres de livres (Mes livres › Ajouter un livre, lot A, 10/12/2026).
 * Lecteur intégré au navigateur quand il existe (BarcodeDetector : Chrome, Android, Edge), sinon ZXing (Safari sur
 * iPhone, Firefox), bibliothèque libre hébergée sur le site et chargée seulement au moment du scan. Chaque numéro ISBN
 * lu (978 ou 979, chiffre de contrôle vérifié) s'ajoute à la liste ; on peut aussi taper ou coller les numéros. Rien
 * n'est envoyé avant le bouton « Ajouter ces livres ». L'image de la caméra reste sur le téléphone.
 */
export default class extends Controller {
    static targets = ['start', 'camera', 'video', 'status', 'list', 'submit', 'unsupported'];

    connect() {
        this.supported = !!navigator.mediaDevices?.getUserMedia;
        this.startTarget.hidden = !this.supported;
        this.unsupportedTarget.hidden = this.supported;
        this.refresh();
    }

    disconnect() {
        this.stop();
    }

    async start() {
        try {
            this.read = await this.reader();
            this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        } catch (e) {
            this.say(e && e.name === 'NotAllowedError'
                ? 'La caméra est refusée. Autorisez-la dans les réglages du navigateur, ou tapez les numéros ci-dessous.'
                : 'La caméra ne démarre pas. Tapez les numéros ci-dessous.');
            this.cameraTarget.hidden = false;
            return;
        }
        this.videoTarget.srcObject = this.stream;
        this.cameraTarget.hidden = false;
        this.startTarget.hidden = true;
        await this.videoTarget.play().catch(() => {});
        this.say('Placez le code-barres au dos du livre dans le cadre.');
        this.timer = setInterval(() => this.scan(), 300);
    }

    stop() {
        clearInterval(this.timer);
        this.timer = null;
        this.stream?.getTracks().forEach((t) => t.stop());
        this.stream = null;
        if (this.hasCameraTarget) {
            this.cameraTarget.hidden = true;
            this.startTarget.hidden = !this.supported;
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
        reader.setHints(new Map([[zx.DecodeHintType.POSSIBLE_FORMATS, [zx.BarcodeFormat.EAN_13]], [zx.DecodeHintType.TRY_HARDER, true]]));
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        return async (video) => {
            // Bande centrale de l'image (là où l'on vise), réduite : plus rapide sur un téléphone
            const w = video.videoWidth, h = video.videoHeight;
            const cw = Math.min(w, 960), ch = Math.round(cw * 0.45);
            const sw = w * 0.9, sh = sw * 0.45;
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
        if (this.numbers().includes(isbn)) {
            this.say(`${isbn} est déjà dans la liste.`);
            return;
        }
        const text = this.listTarget.value.trim();
        this.listTarget.value = (text ? text + '\n' : '') + isbn;
        navigator.vibrate?.(80);
        this.say(`Ajouté à la liste : ${isbn}. Livre suivant !`);
        this.refresh();
    }

    refresh() {
        const n = this.numbers().length;
        this.submitTarget.disabled = n === 0;
        this.submitTarget.textContent = n > 1 ? `Ajouter ces ${n} livres` : (n === 1 ? 'Ajouter ce livre' : 'Ajouter ces livres');
    }

    numbers() {
        return this.listTarget.value.split(/[\s,;]+/).map((s) => s.replace(/[^0-9Xx]/g, '')).filter((s) => s.length >= 10);
    }

    valid(isbn) {
        if (!/^97[89]\d{10}$/.test(isbn)) return false;
        const sum = [...isbn.slice(0, 12)].reduce((acc, d, i) => acc + Number(d) * (i % 2 ? 3 : 1), 0);
        return (10 - (sum % 10)) % 10 === Number(isbn[12]);
    }

    say(text) {
        this.statusTarget.textContent = text;
    }
}
