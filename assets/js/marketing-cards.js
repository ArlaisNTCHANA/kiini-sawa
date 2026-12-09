/*
 * Admin › Marketing (09/12/2026) : fabrique dans le navigateur les images à publier (carte de citation carrée,
 * Statut WhatsApp / Story, carrousel Instagram), aux couleurs du site (lues dans les variables CSS) et avec ses
 * polices. Rien n'est envoyé : l'image est téléchargée par l'administrateur.
 */
(function () {
    const root = document.getElementById('mk-images');
    if (!root) return;

    const css = getComputedStyle(document.documentElement);
    const v = (name, fallback) => (css.getPropertyValue(name) || '').trim() || fallback;
    const C = {
        dark: v('--primary-dark', '#1F4D3A'), primary: v('--primary', '#2E6B53'), gold: v('--gold', '#C8962E'),
        cream: v('--bg', '#FAF7F0'), fg: v('--fg', '#1E2621'), muted: v('--fg-muted', '#66706A'), white: '#FFFFFF',
    };
    const SERIF = '"Playfair Display", Georgia, serif';
    const SANS = 'Inter, "Helvetica Neue", Arial, sans-serif';

    const d = root.dataset;
    const quote = d.quote || '';
    const verse = d.verse || '';
    const slides = JSON.parse(d.slides || '[]');

    function wrap(ctx, text, maxWidth) {
        const lines = [];
        for (const para of String(text).split('\n')) {
            let line = '';
            // Typographie française : « ? ! : ; » ne commencent jamais une ligne, « ne la termine jamais (espace fine insécable).
            const typo = para.replace(/[ \u00a0]+([?!:;»])/g, '\u202f$1').replace(/«[ \u00a0]+/g, '«\u202f');
            for (const word of typo.split(/[ \t]+/).filter(Boolean)) {
                const test = line ? line + ' ' + word : word;
                if (ctx.measureText(test).width > maxWidth && line) { lines.push(line); line = word; } else { line = test; }
            }
            lines.push(line);
        }
        return lines;
    }

    /** Texte centré dans une zone : la taille baisse jusqu'à ce que tout tienne. */
    function fitText(ctx, text, { x, y, w, h, font, max, min, color, lineHeight = 1.3, align = 'center', weight = '' }) {
        let size = max, lines;
        do {
            ctx.font = `${weight} ${size}px ${font}`.trim();
            lines = wrap(ctx, text, w);
            if (lines.length * size * lineHeight <= h) break;
            size -= 2;
        } while (size > min);
        const total = lines.length * size * lineHeight;
        let cy = y + (h - total) / 2 + size;
        ctx.fillStyle = color;
        ctx.textAlign = align;
        const tx = align === 'center' ? x + w / 2 : x;
        for (const l of lines) { ctx.fillText(l, tx, cy); cy += size * lineHeight; }
        return size;
    }

    function brand(ctx, W, H, tone) {
        const y = H - 110;
        const light = tone === 'dark';
        // Monogramme « KS » et filet d'or, comme le logo du site
        ctx.fillStyle = light ? C.white : C.dark;
        roundRect(ctx, W / 2 - 230, y - 44, 76, 76, 20); ctx.fill();
        ctx.fillStyle = light ? C.dark : C.white;
        ctx.font = `700 34px ${SERIF}`; ctx.textAlign = 'center'; ctx.fillText('KS', W / 2 - 192, y + 4);
        ctx.fillStyle = C.gold; ctx.fillRect(W / 2 - 204, y + 16, 24, 4);
        ctx.textAlign = 'left';
        ctx.fillStyle = light ? C.white : C.dark;
        ctx.font = `700 40px ${SERIF}`; ctx.fillText('KIINI SAWA', W / 2 - 134, y + 2);
        ctx.fillStyle = light ? 'rgba(255,255,255,.75)' : C.muted;
        ctx.font = `500 26px ${SANS}`; ctx.fillText('kiinisawa.com', W / 2 - 132, y + 38);
    }

    function roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
    }

    function card({ W, H, tone, text, source, kicker, page }) {
        const c = document.createElement('canvas');
        c.width = W; c.height = H;
        const ctx = c.getContext('2d');
        const dark = tone === 'dark';
        ctx.fillStyle = dark ? C.dark : C.cream; ctx.fillRect(0, 0, W, H);
        // Cadre fin et guillemet d'or
        ctx.strokeStyle = dark ? 'rgba(200,150,46,.45)' : 'rgba(31,77,58,.18)'; ctx.lineWidth = 3;
        ctx.strokeRect(48, 48, W - 96, H - 96);
        const top = H > W ? 260 : 150;
        if (kicker) {
            ctx.fillStyle = C.gold; ctx.font = `700 28px ${SANS}`; ctx.textAlign = 'center';
            ctx.fillText(kicker.toUpperCase().split('').join(' '), W / 2, top - 30);
        } else {
            ctx.fillStyle = C.gold; ctx.font = `700 160px ${SERIF}`; ctx.textAlign = 'center'; ctx.fillText('«', W / 2, top + 40);
        }
        const bottom = 230;
        const zone = { x: 130, y: top + 70, w: W - 260, h: H - top - 70 - bottom - (source ? 90 : 0) };
        fitText(ctx, text, { ...zone, font: SERIF, max: H > W ? 74 : 62, min: 26, color: dark ? C.white : C.fg, lineHeight: 1.32 });
        if (source) {
            ctx.fillStyle = C.gold; ctx.fillRect(W / 2 - 40, H - bottom - 60, 80, 4);
            ctx.fillStyle = dark ? 'rgba(255,255,255,.85)' : C.muted; ctx.font = `500 30px ${SANS}`; ctx.textAlign = 'center';
            ctx.fillText(source, W / 2, H - bottom - 12);
        }
        if (page) {
            ctx.fillStyle = dark ? 'rgba(255,255,255,.6)' : C.muted; ctx.font = `600 26px ${SANS}`; ctx.textAlign = 'right';
            ctx.fillText(page, W - 90, 110);
        }
        brand(ctx, W, H, tone);
        return c;
    }

    function add(canvas, label, name) {
        const box = document.createElement('div');
        box.className = 'mk-image';
        box.appendChild(canvas);
        const p = document.createElement('p'); p.textContent = label; box.appendChild(p);
        const a = document.createElement('a');
        a.className = 'ks-btn ks-btn--ghost ks-btn--sm'; a.textContent = 'Télécharger';
        a.href = '#'; a.addEventListener('click', (e) => {
            e.preventDefault();
            canvas.toBlob((blob) => {
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a'); link.href = url; link.download = `kiini-${d.file}-${name}.png`;
                document.body.appendChild(link); link.click(); link.remove(); setTimeout(() => URL.revokeObjectURL(url), 2000);
            }, 'image/png');
        });
        box.appendChild(a);
        root.appendChild(box);
    }

    async function draw() {
        try {
            await Promise.all([document.fonts.load(`700 40px "Playfair Display"`), document.fonts.load(`500 30px Inter`), document.fonts.load(`700 30px Inter`)]);
        } catch (e) { /* polices de secours */ }
        const main = quote || d.title;
        const src = quote ? d.source : '';
        add(card({ W: 1080, H: 1080, tone: 'dark', text: main, source: src }), 'Carré (Instagram, Facebook)', 'carre');
        add(card({ W: 1080, H: 1920, tone: 'dark', text: main, source: src }), 'Vertical (Statut WhatsApp, Story)', 'statut');
        if (verse) {
            add(card({ W: 1080, H: 1080, tone: 'light', text: verse, source: d.verseRef + ' (Segond 1910)' }), 'Verset, carré clair', 'verset');
        }
        slides.forEach((s, i) => {
            const first = i === 0;
            add(card({ W: 1080, H: 1350, tone: first || i === slides.length - 1 ? 'dark' : 'light', text: s, kicker: first ? '' : '', page: `${i + 1}/${slides.length}` }),
                `Carrousel ${i + 1}/${slides.length} (Instagram, Facebook)`, `carrousel-${i + 1}`);
        });
    }
    draw();
})();
